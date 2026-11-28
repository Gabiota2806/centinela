<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Enums\TriagePriority;
use App\Enums\TriageStatus;
use App\Enums\UserRole;
use App\Livewire\Patients\PatientDirectory;
use App\Models\Neighborhood;
use App\Models\Patient;
use App\Models\Triage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Tests\TestCase;

class OwaspHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        RateLimiter::clear('auth-login');
    }

    public function test_rate_limiting_bloquea_fuerza_bruta_en_login_por_cuenta_e_ip(): void
    {
        $user = User::factory()->create([
            'email' => 'enfermero@caps.local',
        ]);

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->post('/login', [
                'email' => $user->email,
                'password' => 'clave-incorrecta',
            ])->assertStatus(302);
        }

        $blocked = $this->post('/login', [
            'email' => $user->email,
            'password' => 'clave-incorrecta',
        ]);

        $blocked->assertStatus(429);
        $this->assertNotNull($blocked->headers->get('Retry-After'));

        // Otra cuenta desde la misma IP no queda bloqueada por un único usuario fallido
        // hasta alcanzar el umbral global anti password-spraying por IP.
        $otherAccount = $this->post('/login', [
            'email' => 'otra-cuenta@caps.local',
            'password' => 'clave-incorrecta',
        ]);
        $otherAccount->assertStatus(302);
    }

    public function test_rate_limiting_bloquea_password_spraying_masivo_desde_misma_ip(): void
    {
        for ($attempt = 1; $attempt <= 20; $attempt++) {
            $this->post('/login', [
                'email' => "usuario{$attempt}@caps.local",
                'password' => 'clave-incorrecta',
            ])->assertStatus(302);
        }

        $this->post('/login', [
            'email' => 'usuario21@caps.local',
            'password' => 'clave-incorrecta',
        ])->assertStatus(429);
    }

    public function test_rate_limiting_protege_registro_y_recuperacion_de_contrasena(): void
    {
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->post('/register', [
                'name' => '',
                'email' => 'invalido',
                'password' => '123',
            ])->assertStatus(302);
        }

        $this->post('/register', [
            'name' => 'Nuevo',
            'email' => 'nuevo@caps.local',
            'password' => 'PasswordSeguro123!',
            'password_confirmation' => 'PasswordSeguro123!',
        ])->assertStatus(429);

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->post('/forgot-password', [
                'email' => 'nadie@caps.local',
            ])->assertStatus(302);
        }

        $this->post('/forgot-password', [
            'email' => 'nadie@caps.local',
        ])->assertStatus(429);
    }

    public function test_rate_limiting_protege_confirmacion_y_actualizacion_de_contrasena(): void
    {
        $user = User::factory()->create();

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->actingAs($user)->post('/confirm-password', [
                'password' => 'clave-erronea',
            ])->assertStatus(302);
        }

        $this->actingAs($user)->post('/confirm-password', [
            'password' => 'clave-erronea',
        ])->assertStatus(429);

        for ($attempt = 1; $attempt <= 6; $attempt++) {
            $this->actingAs($user)->put('/password', [
                'current_password' => 'clave-erronea',
                'password' => 'NuevaClave123!',
                'password_confirmation' => 'NuevaClave123!',
            ])->assertStatus(302);
        }

        $this->actingAs($user)->put('/password', [
            'current_password' => 'clave-erronea',
            'password' => 'NuevaClave123!',
            'password_confirmation' => 'NuevaClave123!',
        ])->assertStatus(429);
    }

    public function test_buscador_de_pacientes_y_barrios_resisten_payloads_de_inyeccion_sql(): void
    {
        $admission = User::factory()->admission()->create();
        $neighborhood = Neighborhood::factory()->create(['name' => 'San Miguel']);

        Patient::factory()->create([
            'dni' => '32100111',
            'first_name' => 'María',
            'last_name' => 'Gómez',
            'neighborhood_id' => $neighborhood->id,
        ]);
        Patient::factory()->create([
            'dni' => '35999888',
            'first_name' => 'Carlos',
            'last_name' => 'Benítez',
            'neighborhood_id' => $neighborhood->id,
        ]);

        $payloads = [
            "' OR '1'='1",
            "'; DROP TABLE patients; --",
            "1' UNION SELECT id, email, password, role, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL FROM users --",
            '%" OR 1=1 --',
        ];

        foreach ($payloads as $payload) {
            Livewire::actingAs($admission)
                ->test(PatientDirectory::class)
                ->set('search', $payload)
                ->assertDontSee('32100111')
                ->assertDontSee('35999888');

            $this->assertCount(0, Neighborhood::query()->search($payload)->get());
        }

        $this->assertDatabaseCount('patients', 2);
        $this->assertDatabaseCount('neighborhoods', 1);
    }

    public function test_vistas_clinicas_escapan_payloads_xss_almacenados(): void
    {
        $director = User::factory()->director()->create();
        $nurse = User::factory()->triageNurse()->create();
        $neighborhood = Neighborhood::factory()->create(['name' => 'Barrio <script>alert("barrio")</script>']);

        $patient = Patient::factory()->create([
            'dni' => '40123456',
            'first_name' => '<script>alert("xss-nombre")</script>',
            'last_name' => '<img src=x onerror=alert(1)>',
            'address' => 'Calle <svg onload=alert(2)> 123',
            'neighborhood_id' => $neighborhood->id,
        ]);

        Triage::factory()->create([
            'patient_id' => $patient->id,
            'user_id' => $nurse->id,
            'symptoms' => '<script>document.cookie</script> Fiebre persistente',
            'algorithmic_priority' => TriagePriority::YELLOW,
            'final_priority' => TriagePriority::YELLOW,
            'status' => TriageStatus::PENDING_CONSULTATION,
        ]);

        $patientsResponse = $this->actingAs($director)->get('/pacientes');
        $patientsResponse->assertOk();
        $patientsResponse->assertDontSee('<script>alert("xss-nombre")</script>', false);
        $patientsResponse->assertDontSee('<img src=x onerror=alert(1)>', false);
        $patientsResponse->assertDontSee('<script>alert("barrio")</script>', false);
        $patientsResponse->assertSee('<script>alert("xss-nombre")</script>');

        $queueResponse = $this->actingAs($director)->get('/consultas');
        $queueResponse->assertOk();
        $queueResponse->assertDontSee('<script>alert("xss-nombre")</script>', false);
        $queueResponse->assertDontSee('<img src=x onerror=alert(1)>', false);
        $queueResponse->assertDontSee('<script>alert("barrio")</script>', false);
        $queueResponse->assertSee('<script>alert("xss-nombre")</script>');

        $triageResponse = $this->actingAs($director)->get('/triage');
        $triageResponse->assertOk();
        $triageResponse->assertDontSee('<script>document.cookie</script>', false);
        $triageResponse->assertDontSee('<script>alert("xss-nombre")</script>', false);
        $triageResponse->assertSee('<script>document.cookie</script>');
    }

    public function test_registro_publico_y_perfil_bloquean_escalada_de_privilegios_por_mass_assignment(): void
    {
        $this->post('/register', [
            'name' => 'Atacante Registro',
            'email' => 'atacante-reg@caps.local',
            'password' => 'PasswordSeguro123!',
            'password_confirmation' => 'PasswordSeguro123!',
            'role' => UserRole::DIRECTOR->value,
        ])->assertRedirect(route('dashboard', absolute: false));

        $registered = User::query()->where('email', 'atacante-reg@caps.local')->firstOrFail();
        $this->assertSame(UserRole::ADMISSION, $registered->role);

        $this->actingAs($registered)
            ->patch('/profile', [
                'name' => 'Atacante Perfil',
                'email' => 'atacante-reg@caps.local',
                'role' => UserRole::DIRECTOR->value,
            ])
            ->assertRedirect('/profile');

        $registered->refresh();
        $this->assertSame(UserRole::ADMISSION, $registered->role);
        $this->actingAs($registered)->get('/epidemiologia/configuracion')->assertForbidden();
    }

    public function test_configuracion_de_cookies_y_serializacion_de_sesion_es_segura(): void
    {
        $this->assertTrue((bool) config('session.http_only'));
        $this->assertContains(config('session.same_site'), ['lax', 'strict']);
        $this->assertSame('json', config('session.serialization'));
    }
}
