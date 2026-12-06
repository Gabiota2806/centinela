<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_la_raiz_redirige_al_login_cuando_no_hay_sesion(): void
    {
        $this->get('/')->assertRedirect(route('login'));
    }

    public function test_la_raiz_redirige_a_la_pantalla_inicial_del_rol_cuando_hay_sesion(): void
    {
        $nurse = User::factory()->create(['role' => UserRole::TRIAGE_NURSE]);

        $this->actingAs($nurse)
            ->get('/')
            ->assertRedirect(route('triage.index'));
    }
}
