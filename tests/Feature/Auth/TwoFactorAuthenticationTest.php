<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\Auth\TotpService;
use App\Services\Auth\TwoFactorSessionManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class TwoFactorAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        RateLimiter::clear('auth-two-factor');
    }

    public function test_primer_ingreso_obliga_a_configurar_2fa_con_qr_local_y_muestra_codigos_una_sola_vez(): void
    {
        $totp = app(TotpService::class);
        $user = User::factory()->doctor()->create();

        // Paso 1: credenciales válidas -> redirige a configuración 2FA sin autenticar todavía.
        $this->post('/ingresar', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect('/autenticacion/configurar');

        $this->assertGuest();

        // No puede entrar a rutas protegidas antes de completar 2FA.
        $this->get('/consultas')->assertRedirect('/ingresar');

        // Paso 2: pantalla de enrolamiento con QR SVG inline local.
        $setupPage = $this->get('/autenticacion/configurar');
        $setupPage
            ->assertOk()
            ->assertSee('Activá la verificación en dos pasos')
            ->assertSee('data-testid="two-factor-qr"', false)
            ->assertSee('<svg', false);

        $pendingSecret = (string) session(TwoFactorSessionManager::SETUP_SECRET_KEY);
        $this->assertNotEmpty($pendingSecret);

        // Código incorrecto mantiene sesión sin autenticar.
        $this->from('/autenticacion/configurar')
            ->post('/autenticacion/configurar', ['code' => '000000'])
            ->assertRedirect('/autenticacion/configurar')
            ->assertSessionHasErrors(['code' => trans('auth.two_factor_invalid')]);
        $this->assertGuest();

        // Código válido activa 2FA, cifra secreto, autentica y muestra códigos de recuperación.
        $validCode = $totp->getCurrentCode($pendingSecret);

        $this->post('/autenticacion/configurar', ['code' => $validCode])
            ->assertRedirect('/autenticacion/codigos-recuperacion');

        $this->assertAuthenticatedAs($user);

        $user->refresh();
        $this->assertTrue($user->hasTwoFactorEnabled());
        $this->assertSame($pendingSecret, $user->two_factor_secret);
        $this->assertNotSame($pendingSecret, $user->getRawOriginal('two_factor_secret'));
        $this->assertCount(TotpService::RECOVERY_CODES_COUNT, $user->two_factor_recovery_codes);

        $this->get('/autenticacion/codigos-recuperacion')
            ->assertOk()
            ->assertSee('Guardá tus códigos de recuperación')
            ->assertSee('data-testid="recovery-codes-list"', false);

        // Confirmar lectura de códigos limpia la sesión y redirige al módulo del rol.
        $this->post('/autenticacion/codigos-recuperacion/confirmar')
            ->assertRedirect('/consultas');

        // Volver a consultar la ruta de códigos ya no los vuelve a mostrar.
        $this->get('/autenticacion/codigos-recuperacion')
            ->assertRedirect('/consultas');
    }

    public function test_desafio_2fa_bloquea_reuso_de_codigo_y_acepta_codigo_de_recuperacion_unico(): void
    {
        $totp = app(TotpService::class);
        $secret = $totp->generateSecret();
        $recoveryCodes = ['ABCD-2345', 'EFGH-6789'];
        $user = User::factory()->director()->withTwoFactor($secret, $recoveryCodes)->create();

        // Ingreso normal con TOTP.
        $this->post('/ingresar', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect('/autenticacion/verificar');

        $this->get('/autenticacion/verificar')
            ->assertOk()
            ->assertSee('Confirmá tu identidad');

        $code = $totp->getCurrentCode($secret);

        $this->post('/autenticacion/verificar', ['code' => $code])
            ->assertRedirect('/inicio');
        $this->assertAuthenticatedAs($user);

        // Cerrar sesión e intentar reutilizar exactamente el mismo código TOTP dentro de la misma ventana.
        $this->post('/salir');
        $this->assertGuest();

        $this->post('/ingresar', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect('/autenticacion/verificar');

        $this->from('/autenticacion/verificar')
            ->post('/autenticacion/verificar', ['code' => $code])
            ->assertRedirect('/autenticacion/verificar')
            ->assertSessionHasErrors(['code' => trans('auth.two_factor_reused')]);
        $this->assertGuest();

        // Usar código de recuperación válido de un solo uso.
        $this->post('/autenticacion/verificar', ['recovery_code' => 'abcd-2345'])
            ->assertRedirect('/inicio');
        $this->assertAuthenticatedAs($user);

        $user->refresh();
        $this->assertCount(1, $user->two_factor_recovery_codes);

        // El código consumido ya no vuelve a funcionar.
        $this->post('/salir');
        $this->post('/ingresar', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect('/autenticacion/verificar');

        $this->from('/autenticacion/verificar')
            ->post('/autenticacion/verificar', ['recovery_code' => 'ABCD-2345'])
            ->assertRedirect('/autenticacion/verificar')
            ->assertSessionHasErrors(['recovery_code' => trans('auth.two_factor_recovery_invalid')]);
        $this->assertGuest();
    }

    public function test_todos_los_roles_requieren_2fa_obligatorio(): void
    {
        foreach (UserRole::cases() as $role) {
            $user = User::factory()->create(['role' => $role]);

            $this->post('/ingresar', [
                'email' => $user->email,
                'password' => 'password',
            ])->assertRedirect('/autenticacion/configurar');

            $this->assertGuest();
            $this->post('/autenticacion/cancelar')->assertRedirect('/ingresar');
        }
    }

    public function test_desafio_2fa_aplica_rate_limiting_y_responde_429(): void
    {
        $user = User::factory()->withTwoFactor()->create();

        $this->post('/ingresar', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect('/autenticacion/verificar');

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->post('/autenticacion/verificar', ['code' => '999999'])
                ->assertStatus(302);
        }

        $this->post('/autenticacion/verificar', ['code' => '999999'])
            ->assertStatus(429)
            ->assertSee('Demasiados intentos');
    }

    public function test_sesion_pendiente_2fa_expirada_o_inexistente_redirige_al_login(): void
    {
        $this->get('/autenticacion/verificar')
            ->assertRedirect('/ingresar')
            ->assertSessionHasErrors(['email' => trans('auth.two_factor_expired')]);

        $this->get('/autenticacion/configurar')
            ->assertRedirect('/ingresar')
            ->assertSessionHasErrors(['email' => trans('auth.two_factor_expired')]);
    }

    public function test_duracion_de_sesion_extendida_para_guardia_de_8_horas(): void
    {
        $sessionConfig = require config_path('session.php');

        $this->assertGreaterThanOrEqual(480, (int) $sessionConfig['lifetime']);
        $this->assertFalse((bool) $sessionConfig['expire_on_close']);
    }
}
