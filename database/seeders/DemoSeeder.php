<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Seeder idempotente de datos iniciales para demo/despliegue en produccion.
 * No depende de Faker (compatible con composer install --no-dev).
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(NeighborhoodSeeder::class);

        $defaultPassword = (string) (getenv('CENTINELA_DEMO_PASSWORD') ?: 'CentinelaDemo2026!');

        $users = [
            [
                'name' => 'Recepcion Admision',
                'email' => 'admision@centinela.local',
                'role' => UserRole::ADMISSION,
            ],
            [
                'name' => 'Enfermeria Triage',
                'email' => 'triage@centinela.local',
                'role' => UserRole::TRIAGE_NURSE,
            ],
            [
                'name' => 'Dr. Guardia Clinica',
                'email' => 'medico@centinela.local',
                'role' => UserRole::DOCTOR,
            ],
            [
                'name' => 'Direccion CAPS',
                'email' => 'director@centinela.local',
                'role' => UserRole::DIRECTOR,
            ],
            [
                'name' => 'Administrador del Sistema',
                'email' => 'admin@centinela.local',
                'role' => UserRole::ADMIN,
            ],
        ];

        foreach ($users as $item) {
            User::firstOrCreate(
                ['email' => $item['email']],
                [
                    'name' => $item['name'],
                    'role' => $item['role'],
                    'password' => $defaultPassword,
                    'email_verified_at' => now(),
                ],
            );
        }
    }
}
