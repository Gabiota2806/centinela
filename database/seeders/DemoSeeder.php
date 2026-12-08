<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Seeder idempotente de datos iniciales para demo/despliegue en produccion.
 * No depende de Faker (compatible con composer install --no-dev).
 */
class DemoSeeder extends Seeder
{
    public const DEFAULT_DEV_PASSWORD = 'CentinelaDemo2026!';

    public const MIN_PRODUCTION_PASSWORD_LENGTH = 12;

    public function run(): void
    {
        $this->call([
            NeighborhoodSeeder::class,
            HealthCenterSeeder::class,
        ]);

        $isProduction = app()->isProduction();
        $defaultPassword = $this->resolveInitialPassword($isProduction);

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
                    'must_change_password' => $isProduction,
                    'email_verified_at' => now(),
                ],
            );
        }
    }

    /**
     * Resuelve la contraseña inicial exigiendo una clave robusta y propia en producción (Ley N.º 25.326 · H-02).
     */
    private function resolveInitialPassword(bool $isProduction): string
    {
        $rawEnv = getenv('CENTINELA_DEMO_PASSWORD');
        $configured = trim(is_string($rawEnv) && $rawEnv !== ''
            ? $rawEnv
            : (string) config('centinela.demo_password', ''));

        $isPlaceholder = $configured === ''
            || str_starts_with($configured, 'REEMPLAZAR_POR_')
            || $configured === self::DEFAULT_DEV_PASSWORD;

        if ($isProduction) {
            if ($isPlaceholder || mb_strlen($configured) < self::MIN_PRODUCTION_PASSWORD_LENGTH) {
                throw new RuntimeException(
                    'En producción (APP_ENV=production), CENTINELA_DEMO_PASSWORD es obligatoria, '
                    .'debe tener al menos '.self::MIN_PRODUCTION_PASSWORD_LENGTH.' caracteres '
                    .'y no puede coincidir con la clave de ejemplo ni con un placeholder (Ley N.º 25.326 · H-02).'
                );
            }

            return $configured;
        }

        return $isPlaceholder ? self::DEFAULT_DEV_PASSWORD : $configured;
    }
}
