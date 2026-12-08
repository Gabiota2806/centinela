<?php

declare(strict_types=1);

namespace Tests\Feature\Compliance;

use App\Enums\TriageStatus;
use App\Models\Patient;
use App\Models\Triage;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * CEN-53: controles verificables de protección de datos personales
 * (Ley N° 25.326, arts. 9 y 10) citados como evidencia en
 * docs/compliance/ley_25326_audit.md.
 */
class PersonalDataProtectionTest extends TestCase
{
    use RefreshDatabase;

    /** Atributos identificatorios del paciente (docs/specs/00_contracts.md §4.1). */
    private const PII_KEYS = ['dni', 'first_name', 'last_name', 'full_name', 'phone', 'address', 'birth_date'];

    public function test_no_existe_registro_publico_de_cuentas(): void
    {
        $this->get('/register')->assertNotFound();

        $this->post('/register', [
            'name' => 'Intruso',
            'email' => 'intruso@example.com',
            'password' => 'password-segura-123',
            'password_confirmation' => 'password-segura-123',
        ])->assertNotFound();

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'intruso@example.com']);
    }

    public function test_la_raiz_redirige_al_login_y_no_ofrece_registrarse(): void
    {
        $this->get('/')->assertRedirect(route('login'));
        $this->get('/ingresar')->assertOk()->assertDontSee('/register');
    }

    /**
     * @return array<string, array{string}>
     */
    public static function rutasConDatosPersonales(): array
    {
        return [
            'padrón de pacientes' => ['/pacientes'],
            'alta de pacientes' => ['/pacientes/nuevo'],
            'triage' => ['/triage'],
            'cola médica' => ['/consultas'],
            'dashboard' => ['/inicio'],
            'configuración epidemiológica' => ['/epidemiologia/configuracion'],
            'gestión de personal' => ['/personal'],
        ];
    }

    public function test_no_existe_autoedicion_ni_autoeliminacion_de_perfil_hallazgo_h04(): void
    {
        $user = User::factory()->director()->create();

        $this->actingAs($user)->get('/perfil')->assertNotFound();
        $this->actingAs($user)->patch('/perfil', ['name' => 'Otro'])->assertNotFound();
        $this->actingAs($user)->delete('/perfil', ['password' => 'password'])->assertNotFound();
        $this->actingAs($user)->get('/profile')->assertNotFound();
    }

    #[DataProvider('rutasConDatosPersonales')]
    public function test_un_visitante_sin_sesion_no_accede_a_datos(string $ruta): void
    {
        $this->get($ruta)->assertRedirect('/ingresar');
    }

    public function test_el_consultorio_exige_sesion(): void
    {
        $triage = Triage::factory()->create(['status' => TriageStatus::IN_CONSULTATION]);

        $this->get("/consultas/{$triage->id}")->assertRedirect('/ingresar');
    }

    public function test_las_contrasenas_se_guardan_con_hash_y_no_se_serializan(): void
    {
        $user = User::factory()->withTwoFactor()->create(['password' => 'clave-en-claro-123']);

        $guardada = (string) $user->getRawOriginal('password');
        $this->assertNotSame('clave-en-claro-123', $guardada);
        $this->assertTrue(Hash::check('clave-en-claro-123', $guardada));
        $this->assertSame('bcrypt', password_get_info($guardada)['algoName']);

        $serializado = $user->fresh()->toArray();
        $this->assertArrayNotHasKey('password', $serializado);
        $this->assertArrayNotHasKey('remember_token', $serializado);
        $this->assertArrayNotHasKey('two_factor_secret', $serializado);
        $this->assertArrayNotHasKey('two_factor_recovery_codes', $serializado);
    }

    public function test_el_login_se_bloquea_tras_cinco_intentos_fallidos(): void
    {
        $user = User::factory()->create(['password' => 'clave-correcta-123']);

        foreach (range(1, 5) as $intento) {
            $this->post('/ingresar', ['email' => $user->email, 'password' => "incorrecta-{$intento}"])
                ->assertSessionHasErrors('email');
        }

        // Ni siquiera la contraseña correcta entra mientras dura el bloqueo (throttle:auth-login).
        $this->post('/ingresar', ['email' => $user->email, 'password' => 'clave-correcta-123'])
            ->assertStatus(429)
            ->assertHeader('Retry-After');
        $this->assertGuest();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function rolesConPanelEpidemiologico(): array
    {
        return ['dirección' => ['director'], 'médico' => ['doctor'], 'enfermería' => ['triageNurse']];
    }

    #[DataProvider('rolesConPanelEpidemiologico')]
    public function test_el_dashboard_solo_muestra_agregados_sin_datos_del_paciente(string $estado): void
    {
        $paciente = Patient::factory()->create([
            'dni' => '40123987',
            'first_name' => 'Zulema',
            'last_name' => 'Quiroga Testeo',
            'phone' => '3704-551199',
            'address' => 'Pasaje Inventado 1234',
        ]);
        Triage::factory()->create(['patient_id' => $paciente->id, 'status' => TriageStatus::COMPLETED]);

        $html = $this->actingAs(User::factory()->{$estado}()->create())
            ->get('/inicio')
            ->assertOk()
            ->getContent();

        foreach (['40123987', 'Zulema', 'Quiroga Testeo', '3704-551199', 'Pasaje Inventado'] as $dato) {
            $this->assertStringNotContainsString($dato, $html, "El dashboard expone el dato personal «{$dato}»");
        }
    }

    public function test_la_configuracion_de_produccion_no_expone_errores_y_cifra_la_sesion(): void
    {
        $env = $this->parseEnv(base_path('deploy/caps/.env.prod.example'));

        $this->assertSame('production', $env['APP_ENV']);
        $this->assertSame('false', $env['APP_DEBUG'], 'APP_DEBUG=true mostraría trazas con datos en pantalla');
        $this->assertSame('true', $env['SESSION_ENCRYPT']);
        $this->assertSame('true', $env['SESSION_SECURE_COOKIE'], 'H-03: cookie segura obligatoria en producción');
        $this->assertStringStartsWith('https://', $env['APP_URL']);
        $this->assertStringStartsWith('https://', $env['CENTINELA_HUB_URL']);
        $this->assertSame('https', $env['VITE_REVERB_SCHEME']);
        $this->assertContains($env['LOG_LEVEL'], ['warning', 'error', 'critical', 'alert', 'emergency']);
        $this->assertNotSame(DemoSeeder::DEFAULT_DEV_PASSWORD, $env['CENTINELA_DEMO_PASSWORD']);
        $this->assertStringStartsWith('REEMPLAZAR_POR_', $env['CENTINELA_DEMO_PASSWORD']);
    }

    public function test_la_configuracion_de_produccion_exige_https_y_cookie_segura(): void
    {
        $caddyfile = (string) file_get_contents(base_path('deploy/proxy/Caddyfile'));
        $proxyEnv = $this->parseEnv(base_path('deploy/proxy/.env.example'));

        $this->assertStringContainsString('tls {$CADDY_TLS:internal}', $caddyfile);
        $this->assertStringContainsString('Strict-Transport-Security', $caddyfile);
        $this->assertStringNotContainsString('http://caps.', $caddyfile);
        $this->assertStringNotContainsString('http://hub.', $caddyfile);
        $this->assertSame('internal', $proxyEnv['CADDY_TLS']);
        $this->assertStringNotContainsString('http://', $proxyEnv['CAPS_DOMAIN']);
        $this->assertStringNotContainsString('http://', $proxyEnv['HUB_DOMAIN']);
    }

    public function test_el_script_de_backup_exige_cifrado_aes256_y_permisos_restringidos(): void
    {
        $script = (string) file_get_contents(base_path('deploy/scripts/backup-db.sh'));

        $this->assertStringContainsString('openssl enc -aes-256-cbc -pbkdf2 -iter 600000 -salt', $script);
        $this->assertStringContainsString('BACKUP_PASSPHRASE_FILE', $script);
        $this->assertStringContainsString('BACKUP_PASSPHRASE', $script);
        $this->assertStringContainsString('.sql.gz.enc', $script);
        $this->assertStringContainsString('chmod 600', $script);
    }

    public function test_demo_seeder_aborta_en_produccion_sin_password_segura_propia(): void
    {
        $originalEnv = $this->app['env'];
        $originalDemoPassword = getenv('CENTINELA_DEMO_PASSWORD');

        try {
            $this->app['env'] = 'production';
            putenv('CENTINELA_DEMO_PASSWORD='.DemoSeeder::DEFAULT_DEV_PASSWORD);
            config()->set('centinela.demo_password', DemoSeeder::DEFAULT_DEV_PASSWORD);

            try {
                (new DemoSeeder)->run();
                $this->fail('DemoSeeder debía abortar en producción cuando CENTINELA_DEMO_PASSWORD coincide con la clave de ejemplo.');
            } catch (RuntimeException $exception) {
                $this->assertStringContainsString('H-02', $exception->getMessage());
            }

            putenv('CENTINELA_DEMO_PASSWORD=corta123');
            config()->set('centinela.demo_password', 'corta123');

            try {
                (new DemoSeeder)->run();
                $this->fail('DemoSeeder debía abortar en producción ante contraseña menor a 12 caracteres.');
            } catch (RuntimeException $exception) {
                $this->assertStringContainsString('12 caracteres', $exception->getMessage());
            }

            // Con contraseña segura y propia en producción, crea usuarios y exige cambio inicial
            $strongPassword = 'CentinelaProd!2026#Formosa';
            putenv("CENTINELA_DEMO_PASSWORD={$strongPassword}");
            config()->set('centinela.demo_password', $strongPassword);

            (new DemoSeeder)->run();

            $this->assertSame(5, User::count());
            foreach (User::all() as $seededUser) {
                $this->assertTrue($seededUser->must_change_password, "El usuario {$seededUser->email} debe exigir cambio de contraseña inicial en producción.");
                $this->assertTrue(Hash::check($strongPassword, (string) $seededUser->getRawOriginal('password')));
            }
        } finally {
            $this->app['env'] = $originalEnv;
            if ($originalDemoPassword === false) {
                putenv('CENTINELA_DEMO_PASSWORD');
            } else {
                putenv("CENTINELA_DEMO_PASSWORD={$originalDemoPassword}");
            }
            config()->set('centinela.demo_password', null);
        }
    }

    public function test_la_pantalla_de_admision_muestra_aviso_informativo_ley_25326_art_6(): void
    {
        $admission = User::factory()->admission()->create();

        $this->actingAs($admission)
            ->get('/pacientes/nuevo')
            ->assertOk()
            ->assertSee('Protección de datos personales (Ley N.º 25.326, art. 6)')
            ->assertSee('secreto profesional (Ley N.º 26.529)')
            ->assertSee('derechos de acceso, rectificación y actualización');
    }

    public function test_ningun_log_de_la_aplicacion_incluye_datos_identificatorios(): void
    {
        $llamadas = 0;

        foreach (Finder::create()->files()->in(app_path())->name('*.php') as $archivo) {
            $codigo = $archivo->getContents();

            // Cada llamada a Log::<nivel>(...) o logger(...) hasta el cierre de la sentencia.
            preg_match_all('/(?:Log::\w+|logger)\s*\((.*?)\);/s', $codigo, $coincidencias);

            foreach ($coincidencias[1] as $argumentos) {
                $llamadas++;
                foreach (self::PII_KEYS as $clave) {
                    $this->assertDoesNotMatchRegularExpression(
                        '/[\'"$>]'.$clave.'\b/',
                        $argumentos,
                        "{$archivo->getRelativePathname()} registra «{$clave}» en un log",
                    );
                }
            }
        }

        $this->assertGreaterThan(0, $llamadas, 'El escaneo no encontró ninguna llamada de log: revisar el patrón');
    }

    /**
     * @return array<string, string>
     */
    private function parseEnv(string $ruta): array
    {
        $this->assertFileExists($ruta);
        $valores = [];

        foreach (file($ruta, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $linea) {
            if (str_starts_with(trim($linea), '#') || ! str_contains($linea, '=')) {
                continue;
            }
            [$clave, $valor] = explode('=', $linea, 2);
            $valores[trim($clave)] = trim($valor, " \"'");
        }

        return $valores;
    }
}
