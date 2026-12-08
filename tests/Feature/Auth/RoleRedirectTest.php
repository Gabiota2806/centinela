<?php

namespace Tests\Feature\Auth;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\Auth\TotpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RoleRedirectTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{UserRole, string}>
     */
    public static function rolesYDestinos(): array
    {
        return [
            'admisión' => [UserRole::ADMISSION, '/pacientes'],
            'enfermería de triage' => [UserRole::TRIAGE_NURSE, '/triage'],
            'médico de guardia' => [UserRole::DOCTOR, '/consultas'],
            'dirección' => [UserRole::DIRECTOR, '/inicio'],
            'administrador' => [UserRole::ADMIN, '/personal'],
        ];
    }

    #[DataProvider('rolesYDestinos')]
    public function test_cada_rol_es_redirigido_a_su_pantalla_despues_del_login_y_2fa(UserRole $role, string $destino): void
    {
        $totp = app(TotpService::class);
        $secret = $totp->generateSecret();
        $user = User::factory()->withTwoFactor($secret)->create(['role' => $role]);

        $this->post('/ingresar', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect('/autenticacion/verificar');

        $response = $this->post('/autenticacion/verificar', [
            'code' => $totp->getCurrentCode($secret),
        ]);

        $this->assertAuthenticatedAs($user);
        $response->assertRedirect($destino);
    }

    public function test_enfermero_de_triage_ve_su_nombre_y_rol_al_ingresar(): void
    {
        $totp = app(TotpService::class);
        $secret = $totp->generateSecret();
        $user = User::factory()->triageNurse()->withTwoFactor($secret)->create(['name' => 'Lucía Gómez']);

        $this->post('/ingresar', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect('/autenticacion/verificar');

        $this->post('/autenticacion/verificar', ['code' => $totp->getCurrentCode($secret)])
            ->assertRedirect('/triage');

        $this->get('/triage')
            ->assertOk()
            ->assertSee('Lucía Gómez')
            ->assertSee('Enfermero de Triage');
    }
}
