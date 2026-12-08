<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

/**
 * Gestiona el estado intermedio de verificación en dos pasos antes de emitir
 * la sesión autenticada definitiva y bloquea el reuso (replay) de códigos TOTP.
 */
class TwoFactorSessionManager
{
    public const PENDING_USER_KEY = 'two_factor.pending_user_id';

    public const REMEMBER_KEY = 'two_factor.remember';

    public const EXPIRES_AT_KEY = 'two_factor.expires_at';

    public const SETUP_SECRET_KEY = 'two_factor.setup_secret';

    public const RECOVERY_CODES_ONCE_KEY = 'two_factor.recovery_codes_once';

    private const PENDING_TTL_SECONDS = 600;

    public function begin(Request $request, User $user, bool $remember): void
    {
        $request->session()->regenerate();
        $request->session()->put([
            self::PENDING_USER_KEY => $user->id,
            self::REMEMBER_KEY => $remember,
            self::EXPIRES_AT_KEY => now()->addSeconds(self::PENDING_TTL_SECONDS)->timestamp,
        ]);
        $request->session()->forget(self::SETUP_SECRET_KEY);
    }

    public function resolvePendingUser(Request $request): ?User
    {
        $userId = $request->session()->get(self::PENDING_USER_KEY);
        $expiresAt = (int) $request->session()->get(self::EXPIRES_AT_KEY, 0);

        if (! is_int($userId) || $expiresAt < now()->timestamp) {
            $this->clear($request);

            return null;
        }

        $user = User::query()->find($userId);
        if ($user === null || ! $user->isActive()) {
            $this->clear($request);

            return null;
        }

        return $user;
    }

    public function getOrCreateSetupSecret(Request $request, TotpService $totp): string
    {
        $secret = $request->session()->get(self::SETUP_SECRET_KEY);
        if (is_string($secret) && $secret !== '') {
            return $secret;
        }

        $secret = $totp->generateSecret();
        $request->session()->put(self::SETUP_SECRET_KEY, $secret);

        return $secret;
    }

    public function markTimeSliceAsUsed(User $user, int $timeSlice): bool
    {
        return Cache::add("centinela.totp.used.{$user->id}.{$timeSlice}", true, 90);
    }

    public function completeLogin(Request $request, User $user): void
    {
        $remember = (bool) $request->session()->get(self::REMEMBER_KEY, false);

        Auth::login($user, $remember);
        $this->clear($request);
        $request->session()->regenerate();
    }

    public function clear(Request $request): void
    {
        $request->session()->forget([
            self::PENDING_USER_KEY,
            self::REMEMBER_KEY,
            self::EXPIRES_AT_KEY,
            self::SETUP_SECRET_KEY,
        ]);
    }
}
