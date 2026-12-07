<?php

namespace Database\Factories;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\Auth\TotpService;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'role' => UserRole::ADMISSION,
        ];
    }

    public function admission(): static
    {
        return $this->state(fn (array $attributes) => ['role' => UserRole::ADMISSION]);
    }

    public function triageNurse(): static
    {
        return $this->state(fn (array $attributes) => ['role' => UserRole::TRIAGE_NURSE]);
    }

    public function doctor(): static
    {
        return $this->state(fn (array $attributes) => ['role' => UserRole::DOCTOR]);
    }

    public function director(): static
    {
        return $this->state(fn (array $attributes) => ['role' => UserRole::DIRECTOR]);
    }

    public function admin(): static
    {
        return $this->state(fn (array $attributes) => ['role' => UserRole::ADMIN]);
    }

    public function deactivated(): static
    {
        return $this->state(fn (array $attributes) => ['deactivated_at' => now()]);
    }

    public function mustChangePassword(): static
    {
        return $this->state(fn (array $attributes) => ['must_change_password' => true]);
    }

    /**
     * @param  list<string>|null  $plainRecoveryCodes
     */
    public function withTwoFactor(?string $secret = null, ?array $plainRecoveryCodes = null): static
    {
        return $this->state(function () use ($secret, $plainRecoveryCodes): array {
            $totp = app(TotpService::class);
            $resolvedSecret = $secret ?? $totp->generateSecret();
            $codes = $plainRecoveryCodes ?? $totp->generateRecoveryCodes();

            return [
                'two_factor_secret' => $resolvedSecret,
                'two_factor_recovery_codes' => $totp->hashRecoveryCodes($codes),
                'two_factor_confirmed_at' => now(),
            ];
        });
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
