<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Services\Auth\TotpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_can_be_rendered(): void
    {
        $response = $this->get('/ingresar');

        $response->assertStatus(200);
    }

    public function test_users_can_authenticate_using_the_login_screen_with_two_factor(): void
    {
        $totp = app(TotpService::class);
        $secret = $totp->generateSecret();
        $user = User::factory()->withTwoFactor($secret)->create();

        $loginResponse = $this->post('/ingresar', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        // Sin completar 2FA todavía no se emite sesión autenticada definitiva.
        $this->assertGuest();
        $loginResponse->assertRedirect(route('two-factor.challenge', absolute: false));

        $challengeResponse = $this->post('/autenticacion/verificar', [
            'code' => $totp->getCurrentCode($secret),
        ]);

        $this->assertAuthenticatedAs($user);
        $challengeResponse->assertRedirect(route($user->homeRoute(), absolute: false));
    }

    public function test_users_without_two_factor_are_redirected_to_mandatory_setup(): void
    {
        $user = User::factory()->create();

        $response = $this->post('/ingresar', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertGuest();
        $response->assertRedirect(route('two-factor.setup', absolute: false));
    }

    public function test_users_can_not_authenticate_with_invalid_password(): void
    {
        $user = User::factory()->create();

        $this->post('/ingresar', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $this->assertGuest();
    }

    public function test_deactivated_users_can_not_authenticate(): void
    {
        $user = User::factory()->deactivated()->withTwoFactor()->create();

        $response = $this->from('/ingresar')->post('/ingresar', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertGuest();
        $response
            ->assertRedirect('/ingresar')
            ->assertSessionHasErrors([
                'email' => trans('auth.inactive'),
            ]);
    }

    public function test_users_can_logout(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/salir');

        $this->assertGuest();
        $response->assertRedirect('/');
    }
}
