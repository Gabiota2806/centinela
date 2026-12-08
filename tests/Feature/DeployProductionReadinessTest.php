<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DeployProductionReadinessTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_seeder_is_idempotent_and_creates_all_roles_and_neighborhoods(): void
    {
        $this->seed(DemoSeeder::class);
        $firstNeighborhoodCount = DB::table('neighborhoods')->count();
        $firstHealthCenterCount = DB::table('health_centers')->count();

        $this->seed(DemoSeeder::class);

        $this->assertSame(5, User::count());
        $this->assertGreaterThan(0, $firstNeighborhoodCount);
        $this->assertSame($firstNeighborhoodCount, DB::table('neighborhoods')->count());
        $this->assertSame(17, $firstHealthCenterCount);
        $this->assertSame($firstHealthCenterCount, DB::table('health_centers')->count());

        $expectedRoles = [
            'admision@centinela.local' => UserRole::ADMISSION,
            'triage@centinela.local' => UserRole::TRIAGE_NURSE,
            'medico@centinela.local' => UserRole::DOCTOR,
            'director@centinela.local' => UserRole::DIRECTOR,
            'admin@centinela.local' => UserRole::ADMIN,
        ];

        foreach ($expectedRoles as $email => $role) {
            $user = User::where('email', $email)->first();
            $this->assertNotNull($user, "Falta el usuario demo {$email}");
            $this->assertSame($role, $user->role);
            $this->assertNotNull($user->email_verified_at);
        }
    }

    public function test_trusted_proxies_honor_https_forwarded_headers(): void
    {
        $response = $this->withHeaders([
            'X-Forwarded-Proto' => 'https',
            'X-Forwarded-Host' => 'caps.centinela.example',
            'X-Forwarded-Port' => '443',
        ])->get('/inicio');

        $response->assertRedirect('https://caps.centinela.example/ingresar');
    }

    public function test_production_compose_files_isolate_caps_and_hub_networks_without_db_ports(): void
    {
        $capsCompose = (string) file_get_contents(base_path('deploy/caps/docker-compose.prod.yml'));
        $hubCompose = (string) file_get_contents(base_path('deploy/hub/docker-compose.prod.yml'));

        $this->assertStringContainsString('name: centinela_caps_internal', $capsCompose);
        $this->assertStringNotContainsString('hub_internal', $capsCompose);
        $this->assertStringNotContainsString('5432:5432', $capsCompose);

        $this->assertStringContainsString('name: centinela_hub_internal', $hubCompose);
        $this->assertStringNotContainsString('caps_internal', $hubCompose);
        $this->assertStringNotContainsString('5432:5432', $hubCompose);
    }
}
