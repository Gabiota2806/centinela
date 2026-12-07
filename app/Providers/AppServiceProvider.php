<?php

namespace App\Providers;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureRateLimiters();

        // Acceso a módulos por rol (docs/specs/auth/spec.md §4 · CEN-73).
        Gate::define('access-admission', fn (User $user) => in_array($user->role, [UserRole::ADMISSION, UserRole::TRIAGE_NURSE, UserRole::DIRECTOR], true)
        );

        Gate::define('access-triage', fn (User $user) => in_array($user->role, [UserRole::TRIAGE_NURSE, UserRole::DOCTOR, UserRole::DIRECTOR], true)
        );

        Gate::define('access-doctor', fn (User $user) => in_array($user->role, [UserRole::DOCTOR, UserRole::DIRECTOR], true)
        );

        Gate::define('access-analytics', fn (User $user) => $user->role === UserRole::DIRECTOR
        );

        Gate::define('access-epidemiology', fn (User $user) => $user->role === UserRole::DIRECTOR
        );

        Gate::define('manage-users', fn (User $user) => $user->role === UserRole::ADMIN
        );

        // Reglas de dominio previas: se revisan en los Sprints 3 y 4.
        Gate::define('admit-patient', fn (User $user) => in_array($user->role, [UserRole::ADMISSION, UserRole::TRIAGE_NURSE], true)
        );

        Gate::define('classify-triage', fn (User $user) => in_array($user->role, [UserRole::TRIAGE_NURSE, UserRole::DOCTOR], true)
        );

        Gate::define('clinical-override', fn (User $user) => $user->role === UserRole::DOCTOR
        );

        Gate::define('attend-patient', fn (User $user) => $user->role === UserRole::DOCTOR
        );

        Gate::define('view-epidemiology', fn (User $user) => in_array($user->role, [UserRole::DIRECTOR, UserRole::DOCTOR, UserRole::TRIAGE_NURSE], true)
        );
    }

    /**
     * Define limitadores de tasa para endpoints sensibles de autenticación (OWASP A07 / A04).
     */
    private function configureRateLimiters(): void
    {
        RateLimiter::for('auth-login', static function (Request $request): array {
            $perAccount = max(1, (int) config('security.rate_limits.login_per_account_per_minute', 5));
            $perIp = max($perAccount, (int) config('security.rate_limits.login_per_ip_per_minute', 20));
            $email = Str::transliterate(Str::lower($request->string('email')->toString()));

            return [
                Limit::perMinute($perAccount)->by('login-account|'.$email.'|'.$request->ip()),
                Limit::perMinute($perIp)->by('login-ip|'.$request->ip()),
            ];
        });

        RateLimiter::for('auth-register', static function (Request $request): Limit {
            $limit = max(1, (int) config('security.rate_limits.register_per_minute', 5));

            return Limit::perMinute($limit)->by('register-ip|'.$request->ip());
        });

        RateLimiter::for('auth-password-reset', static function (Request $request): array {
            $limit = max(1, (int) config('security.rate_limits.password_reset_per_minute', 5));
            $email = Str::transliterate(Str::lower($request->string('email')->toString()));

            return [
                Limit::perMinute($limit)->by('password-reset-account|'.$email.'|'.$request->ip()),
                Limit::perMinute($limit * 3)->by('password-reset-ip|'.$request->ip()),
            ];
        });

        RateLimiter::for('auth-password-confirm', static function (Request $request): Limit {
            $limit = max(1, (int) config('security.rate_limits.password_confirm_per_minute', 5));
            $subject = (string) ($request->user()?->getAuthIdentifier() ?? 'guest');

            return Limit::perMinute($limit)->by('password-confirm|'.$subject.'|'.$request->ip());
        });

        RateLimiter::for('auth-password-update', static function (Request $request): Limit {
            $limit = max(1, (int) config('security.rate_limits.password_update_per_minute', 6));
            $subject = (string) ($request->user()?->getAuthIdentifier() ?? 'guest');

            return Limit::perMinute($limit)->by('password-update|'.$subject.'|'.$request->ip());
        });

        RateLimiter::for('auth-two-factor', static function (Request $request): Limit {
            $limit = max(1, (int) config('security.rate_limits.two_factor_per_minute', 5));
            $subject = (string) ($request->session()->get('two_factor.pending_user_id') ?? 'guest');

            return Limit::perMinute($limit)->by('two-factor|'.$subject.'|'.$request->ip());
        });
    }
}
