<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

/**
 * Verifica que el entorno, las rutas canónicas y los mensajes de error de
 * autenticación funcionen íntegramente en español con redirecciones 301
 * desde las rutas heredadas en inglés.
 */
class SpanishLocalizationAndRoutesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        RateLimiter::clear('auth-login');
    }

    public function test_el_entorno_esta_configurado_en_espanol(): void
    {
        $this->assertSame('es', app()->getLocale());
        $this->assertSame('es', config('app.fallback_locale'));
    }

    public function test_las_rutas_publicas_heredadas_en_ingles_redirigen_con_301_a_espanol(): void
    {
        $this->get('/login')->assertStatus(301)->assertRedirect('/ingresar');
        $this->get('/forgot-password')->assertStatus(301)->assertRedirect('/recuperar-contrasena');
        $this->get('/reset-password/token-demo?email=admin@centinela.local')
            ->assertStatus(301)
            ->assertRedirect('/restablecer-contrasena/token-demo?email=admin%40centinela.local');
    }

    public function test_las_rutas_autenticadas_heredadas_en_ingles_redirigen_con_301_a_espanol(): void
    {
        $user = User::factory()->director()->create();

        $this->actingAs($user)->get('/dashboard')->assertStatus(301)->assertRedirect('/inicio');
        $this->actingAs($user)->get('/profile')->assertNotFound();
        $this->actingAs($user)->get('/perfil')->assertNotFound();
        $this->actingAs($user)->get('/confirm-password')->assertStatus(301)->assertRedirect('/confirmar-contrasena');
        $this->actingAs($user)->get('/verify-email')->assertStatus(301)->assertRedirect('/verificar-correo');
    }

    public function test_visitante_sin_sesion_en_ruta_heredada_protegida_es_redirigido_a_ingresar(): void
    {
        $this->get('/dashboard')->assertRedirect('/ingresar');
        $this->get('/inicio')->assertRedirect('/ingresar');
        $this->get('/personal')->assertRedirect('/ingresar');
    }

    public function test_los_errores_de_login_se_muestran_en_espanol(): void
    {
        $user = User::factory()->create([
            'email' => 'guardia@centinela.local',
            'password' => 'ClaveValida123!',
        ]);

        // Credenciales incorrectas
        $this->from('/ingresar')
            ->post('/ingresar', [
                'email' => $user->email,
                'password' => 'ClaveIncorrecta',
            ])
            ->assertRedirect('/ingresar')
            ->assertSessionHasErrors([
                'email' => 'El correo electrónico o la contraseña son incorrectos.',
            ]);

        // Campos vacíos / correo inválido
        $this->from('/ingresar')
            ->post('/ingresar', [
                'email' => 'no-es-un-correo',
                'password' => '',
            ])
            ->assertRedirect('/ingresar')
            ->assertSessionHasErrors([
                'email' => 'Ingresá un correo electrónico válido.',
                'password' => 'El campo contraseña es obligatorio.',
            ]);
    }

    public function test_las_pantallas_de_autenticacion_se_renderizan_en_espanol(): void
    {
        $user = User::factory()->unverified()->create();

        $this->get('/ingresar')
            ->assertOk()
            ->assertSee('Ingresá al sistema')
            ->assertSee('Correo electrónico')
            ->assertSee('Contraseña');

        $this->get('/recuperar-contrasena')
            ->assertOk()
            ->assertSee('Recuperá tu contraseña')
            ->assertSee('Enviar enlace de recuperación')
            ->assertDontSee('Forgot your password?');

        $this->get('/restablecer-contrasena/token-de-prueba')
            ->assertOk()
            ->assertSee('Restablecé tu contraseña')
            ->assertSee('Nueva contraseña')
            ->assertDontSee('Reset Password');

        $this->actingAs($user)
            ->get('/confirmar-contrasena')
            ->assertOk()
            ->assertSee('Confirmá tu contraseña')
            ->assertDontSee('This is a secure area');

        $this->actingAs($user)
            ->get('/verificar-correo')
            ->assertOk()
            ->assertSee('Verificá tu correo electrónico')
            ->assertDontSee('Thanks for signing up!');
    }

    public function test_los_campos_de_contrasena_incluyen_control_para_mostrar_y_ocultar(): void
    {
        $user = User::factory()->create();

        $this->get('/ingresar')
            ->assertOk()
            ->assertSee('data-password-toggle', false)
            ->assertSee('Mostrar contraseña');

        $this->get('/restablecer-contrasena/token-demo')
            ->assertOk()
            ->assertSee('data-password-toggle', false);

        $this->actingAs($user)
            ->get('/confirmar-contrasena')
            ->assertOk()
            ->assertSee('data-password-toggle', false);
    }

    public function test_el_error_429_por_intentos_excesivos_se_renderiza_en_espanol(): void
    {
        $user = User::factory()->create([
            'email' => 'bloqueo@centinela.local',
            'password' => 'ClaveValida123!',
        ]);

        for ($i = 1; $i <= 5; $i++) {
            $this->post('/ingresar', [
                'email' => $user->email,
                'password' => "incorrecta-{$i}",
            ])->assertStatus(302);
        }

        $this->post('/ingresar', [
            'email' => $user->email,
            'password' => 'incorrecta-6',
        ])
            ->assertStatus(429)
            ->assertSee('Demasiados intentos')
            ->assertSee('Volver a ingresar')
            ->assertDontSee('Too Many Requests');
    }
}
