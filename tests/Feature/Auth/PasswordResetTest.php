<?php

namespace Tests\Feature\Auth;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_reset_password_link_screen_can_be_rendered(): void
    {
        $response = $this->get('/recuperar-contrasena');

        $response
            ->assertStatus(200)
            ->assertSee('verificación en dos pasos (2FA)');
    }

    /**
     * @return array<string, array{UserRole}>
     */
    public static function allRolesProvider(): array
    {
        return [
            'admisión' => [UserRole::ADMISSION],
            'enfermería de triage' => [UserRole::TRIAGE_NURSE],
            'médico de guardia' => [UserRole::DOCTOR],
            'dirección' => [UserRole::DIRECTOR],
            'administrador' => [UserRole::ADMIN],
        ];
    }

    #[DataProvider('allRolesProvider')]
    public function test_any_active_role_can_request_and_complete_password_reset_preserving_2fa(UserRole $role): void
    {
        Notification::fake();

        $user = User::factory()->withTwoFactor()->mustChangePassword()->create(['role' => $role]);

        $this->post('/recuperar-contrasena', ['email' => $user->email])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status');

        Notification::assertSentTo($user, ResetPassword::class, function ($notification) use ($user) {
            $this->get('/restablecer-contrasena/'.$notification->token)->assertOk();

            $response = $this->post('/restablecer-contrasena', [
                'token' => $notification->token,
                'email' => $user->email,
                'password' => 'NuevaClaveSegura2026!',
                'password_confirmation' => 'NuevaClaveSegura2026!',
            ]);

            $response
                ->assertSessionHasNoErrors()
                ->assertRedirect(route('login'));

            $user->refresh();
            $this->assertTrue(Hash::check('NuevaClaveSegura2026!', $user->password));
            $this->assertFalse($user->must_change_password);
            // El restablecimiento de contraseña jamás desactiva el 2FA obligatorio.
            $this->assertTrue($user->hasTwoFactorEnabled());

            $this->post('/ingresar', [
                'email' => $user->email,
                'password' => 'NuevaClaveSegura2026!',
            ])->assertRedirect('/autenticacion/verificar');
            $this->assertGuest();

            return true;
        });
    }

    public function test_deactivated_users_cannot_request_or_complete_password_reset(): void
    {
        Notification::fake();

        $user = User::factory()->doctor()->deactivated()->create();

        $this->from('/recuperar-contrasena')
            ->post('/recuperar-contrasena', ['email' => $user->email])
            ->assertRedirect('/recuperar-contrasena')
            ->assertSessionHasErrors([
                'email' => trans('auth.inactive'),
            ]);

        Notification::assertNothingSent();

        // Defensa en profundidad: incluso con un token previo, una cuenta desactivada no puede restablecer clave.
        $token = Password::createToken($user);

        $this->from("/restablecer-contrasena/{$token}")
            ->post('/restablecer-contrasena', [
                'token' => $token,
                'email' => $user->email,
                'password' => 'NuevaClaveSegura2026!',
                'password_confirmation' => 'NuevaClaveSegura2026!',
            ])
            ->assertSessionHasErrors([
                'email' => trans('auth.inactive'),
            ]);

        $this->assertTrue(Hash::check('password', $user->refresh()->password));
    }
}
