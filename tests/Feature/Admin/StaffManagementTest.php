<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Livewire\Admin\UserManagement;
use App\Models\Triage;
use App\Models\User;
use App\Services\Auth\TotpService;
use App\Services\Auth\TwoFactorSessionManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class StaffManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_solo_el_administrador_accede_a_gestion_de_personal_y_no_accede_a_datos_clinicos(): void
    {
        $admin = User::factory()->admin()->create();
        $director = User::factory()->director()->create();
        $doctor = User::factory()->doctor()->create();
        $nurse = User::factory()->triageNurse()->create();
        $admission = User::factory()->admission()->create();

        $this->actingAs($admin)
            ->get('/personal')
            ->assertOk()
            ->assertSee('Gestión de Personal del CAPS')
            ->assertSeeLivewire(UserManagement::class);

        foreach ([$director, $doctor, $nurse, $admission] as $nonAdmin) {
            $this->actingAs($nonAdmin)->get('/personal')->assertForbidden();
        }

        // Separación de responsabilidades: el Administrador no accede a pantallas clínicas ni geoespaciales.
        foreach (['/pacientes', '/pacientes/nuevo', '/triage', '/consultas', '/epidemiologia/configuracion'] as $clinicalRoute) {
            $this->actingAs($admin)->get($clinicalRoute)->assertForbidden();
        }
        $this->actingAs($admin)->getJson('/api/v1/geo/neighborhoods')->assertForbidden();
    }

    public function test_administrador_crea_integrante_y_flujo_completo_obliga_2fa_y_cambio_de_clave(): void
    {
        $admin = User::factory()->admin()->create();

        Livewire::actingAs($admin)
            ->test(UserManagement::class)
            ->call('openCreateModal')
            ->set('createName', 'Dra. Valentina Romero')
            ->set('createEmail', 'VALENTINA@centinela.local')
            ->set('createRole', UserRole::DOCTOR->value)
            ->set('createPassword', 'TempClave2026!')
            ->set('createPasswordConfirmation', 'TempClave2026!')
            ->set('createMustChangePassword', true)
            ->call('createUser')
            ->assertHasNoErrors()
            ->assertSet('showCreateModal', false)
            ->assertSet('statusType', 'success');

        $created = User::query()->where('email', 'valentina@centinela.local')->firstOrFail();
        $this->assertSame('Dra. Valentina Romero', $created->name);
        $this->assertSame(UserRole::DOCTOR, $created->role);
        $this->assertTrue($created->must_change_password);
        $this->assertNotNull($created->email_verified_at);
        $this->assertFalse($created->hasTwoFactorEnabled());

        // Cerrar sesión del admin y simular primer ingreso del nuevo integrante.
        auth()->logout();
        session()->invalidate();

        $this->post('/ingresar', [
            'email' => 'valentina@centinela.local',
            'password' => 'TempClave2026!',
        ])->assertRedirect('/autenticacion/configurar');

        $this->get('/autenticacion/configurar')->assertOk();
        $secret = (string) session(TwoFactorSessionManager::SETUP_SECRET_KEY);
        $totp = app(TotpService::class);

        $this->post('/autenticacion/configurar', [
            'code' => $totp->getCurrentCode($secret),
        ])->assertRedirect('/autenticacion/codigos-recuperacion');

        // Tras confirmar lectura de códigos, el middleware fuerza cambio de clave temporal.
        $this->post('/autenticacion/codigos-recuperacion/confirmar')
            ->assertRedirect('/cambiar-contrasena');

        // Intentar saltar directamente a /consultas vuelve a /cambiar-contrasena.
        $this->get('/consultas')->assertRedirect('/cambiar-contrasena');

        $this->put('/cambiar-contrasena', [
            'current_password' => 'TempClave2026!',
            'password' => 'ClavePropiaMedica2026!',
            'password_confirmation' => 'ClavePropiaMedica2026!',
        ])->assertRedirect('/consultas');

        $created->refresh();
        $this->assertFalse($created->must_change_password);
        $this->assertTrue($created->hasTwoFactorEnabled());
        $this->get('/consultas')->assertOk();
    }

    public function test_administrador_edita_rol_restablece_clave_y_reinicia_2fa(): void
    {
        $admin = User::factory()->admin()->create();
        $staff = User::factory()->admission()->withTwoFactor()->create([
            'name' => 'Carlos Méndez',
            'email' => 'carlos@centinela.local',
        ]);

        // Editar nombre y rol.
        Livewire::actingAs($admin)
            ->test(UserManagement::class)
            ->call('openEditModal', $staff->id)
            ->set('editName', 'Carlos A. Méndez')
            ->set('editRole', UserRole::TRIAGE_NURSE->value)
            ->call('updateUser')
            ->assertHasNoErrors();

        $staff->refresh();
        $this->assertSame('Carlos A. Méndez', $staff->name);
        $this->assertSame(UserRole::TRIAGE_NURSE, $staff->role);

        // Restablecer contraseña con cambio obligatorio.
        Livewire::actingAs($admin)
            ->test(UserManagement::class)
            ->call('openResetPasswordModal', $staff->id)
            ->set('newPassword', 'ResetTemp2026!')
            ->set('newPasswordConfirmation', 'ResetTemp2026!')
            ->set('forcePasswordChange', true)
            ->call('resetUserPassword')
            ->assertHasNoErrors();

        $staff->refresh();
        $this->assertTrue(Hash::check('ResetTemp2026!', $staff->password));
        $this->assertTrue($staff->must_change_password);

        // Reiniciar 2FA.
        Livewire::actingAs($admin)
            ->test(UserManagement::class)
            ->call('promptAction', 'reset_2fa', $staff->id)
            ->call('executeConfirmAction')
            ->assertSet('statusType', 'success');

        $staff->refresh();
        $this->assertFalse($staff->hasTwoFactorEnabled());
        $this->assertNull($staff->two_factor_secret);
        $this->assertNull($staff->two_factor_recovery_codes);
        $this->assertNull($staff->two_factor_confirmed_at);
    }

    public function test_baja_logica_preserva_historial_clinico_expulsa_sesion_activa_y_permite_reactivar(): void
    {
        $admin = User::factory()->admin()->create();
        $nurse = User::factory()->triageNurse()->withTwoFactor()->create(['name' => 'Enfermera Baja']);
        $triage = Triage::factory()->create(['user_id' => $nurse->id]);

        Livewire::actingAs($admin)
            ->test(UserManagement::class)
            ->call('promptAction', 'deactivate', $nurse->id)
            ->call('executeConfirmAction')
            ->assertSet('statusType', 'success');

        $nurse->refresh();
        $this->assertFalse($nurse->isActive());
        $this->assertNotNull($nurse->deactivated_at);
        // No se borra el registro físico ni los triages firmados por la enfermera.
        $this->assertDatabaseHas('users', ['id' => $nurse->id]);
        $this->assertDatabaseHas('triages', ['id' => $triage->id, 'user_id' => $nurse->id]);

        // Si tenía sesión abierta, el middleware EnsureUserIsActive la expulsa inmediatamente.
        $this->actingAs($nurse)
            ->get('/triage')
            ->assertRedirect('/ingresar')
            ->assertSessionHasErrors(['email' => trans('auth.inactive')]);
        $this->assertGuest();

        // Reactivar la cuenta habilita nuevamente su operación.
        Livewire::actingAs($admin)
            ->test(UserManagement::class)
            ->call('promptAction', 'reactivate', $nurse->id)
            ->call('executeConfirmAction')
            ->assertSet('statusType', 'success');

        $nurse->refresh();
        $this->assertTrue($nurse->isActive());
        $this->actingAs($nurse)->get('/triage')->assertOk();
    }

    public function test_salvaguardas_impiden_autodesactivarse_o_quedarse_sin_administrador(): void
    {
        $admin = User::factory()->admin()->create();

        // No puede quitarse su propio rol de Administrador.
        Livewire::actingAs($admin)
            ->test(UserManagement::class)
            ->call('openEditModal', $admin->id)
            ->set('editRole', UserRole::DIRECTOR->value)
            ->call('updateUser')
            ->assertHasErrors(['editRole']);

        // No puede desactivar su propia cuenta.
        Livewire::actingAs($admin)
            ->test(UserManagement::class)
            ->call('promptAction', 'deactivate', $admin->id)
            ->call('executeConfirmAction')
            ->assertSet('statusType', 'warning');

        $admin->refresh();
        $this->assertSame(UserRole::ADMIN, $admin->role);
        $this->assertTrue($admin->isActive());
    }

    public function test_filtros_por_busqueda_rol_y_estado_funcionan_correctamente(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Admin Principal']);
        User::factory()->doctor()->create(['name' => 'Dr. Marcos Silva', 'email' => 'marcos@centinela.local']);
        User::factory()->admission()->deactivated()->create(['name' => 'Rosa Inactiva', 'email' => 'rosa@centinela.local']);

        Livewire::actingAs($admin)
            ->test(UserManagement::class)
            ->set('search', 'Marcos')
            ->assertSee('Dr. Marcos Silva')
            ->assertDontSee('Rosa Inactiva')
            ->set('search', '')
            ->set('statusFilter', 'inactive')
            ->assertSee('Rosa Inactiva')
            ->assertDontSee('Dr. Marcos Silva')
            ->set('statusFilter', 'all')
            ->set('roleFilter', UserRole::DOCTOR->value)
            ->assertSee('Dr. Marcos Silva')
            ->assertDontSee('Admin Principal');
    }
}
