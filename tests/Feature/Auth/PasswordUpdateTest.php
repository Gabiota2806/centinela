<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PasswordUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_with_temporary_password_is_redirected_to_force_password_change(): void
    {
        $user = User::factory()->admission()->mustChangePassword()->create();

        $this->actingAs($user)
            ->get('/pacientes')
            ->assertRedirect('/cambiar-contrasena');

        $this->actingAs($user)
            ->get('/cambiar-contrasena')
            ->assertOk()
            ->assertSee('Definí tu nueva contraseña');
    }

    public function test_forced_password_can_be_updated_and_clears_flag(): void
    {
        $user = User::factory()->admission()->mustChangePassword()->create();

        $response = $this
            ->actingAs($user)
            ->from('/cambiar-contrasena')
            ->put('/cambiar-contrasena', [
                'current_password' => 'password',
                'password' => 'ClavePersonal2026!',
                'password_confirmation' => 'ClavePersonal2026!',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/pacientes');

        $user->refresh();
        $this->assertTrue(Hash::check('ClavePersonal2026!', $user->password));
        $this->assertFalse($user->must_change_password);
    }

    public function test_correct_current_password_must_be_provided_and_new_password_must_differ(): void
    {
        $user = User::factory()->admission()->mustChangePassword()->create();

        $this
            ->actingAs($user)
            ->from('/cambiar-contrasena')
            ->put('/cambiar-contrasena', [
                'current_password' => 'wrong-password',
                'password' => 'ClavePersonal2026!',
                'password_confirmation' => 'ClavePersonal2026!',
            ])
            ->assertSessionHasErrors('current_password')
            ->assertRedirect('/cambiar-contrasena');

        $this
            ->actingAs($user)
            ->from('/cambiar-contrasena')
            ->put('/cambiar-contrasena', [
                'current_password' => 'password',
                'password' => 'password',
                'password_confirmation' => 'password',
            ])
            ->assertSessionHasErrors('password')
            ->assertRedirect('/cambiar-contrasena');
    }

    public function test_user_without_forced_change_is_redirected_to_home_route(): void
    {
        $user = User::factory()->doctor()->create();

        $this->actingAs($user)
            ->get('/cambiar-contrasena')
            ->assertRedirect('/consultas');
    }
}
