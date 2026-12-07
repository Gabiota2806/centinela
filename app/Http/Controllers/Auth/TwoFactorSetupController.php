<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\TotpService;
use App\Services\Auth\TwoFactorSessionManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TwoFactorSetupController extends Controller
{
    public function create(Request $request, TotpService $totp, TwoFactorSessionManager $twoFactorSession): View|RedirectResponse
    {
        $user = $twoFactorSession->resolvePendingUser($request);
        if ($user === null) {
            return redirect()
                ->route('login')
                ->withErrors(['email' => trans('auth.two_factor_expired')]);
        }

        if ($user->hasTwoFactorEnabled()) {
            return redirect()->route('two-factor.challenge');
        }

        $secret = $twoFactorSession->getOrCreateSetupSecret($request, $totp);
        $uri = $totp->provisioningUri($user->email, $secret);

        return view('auth.two-factor-setup', [
            'userEmail' => $user->email,
            'secret' => $secret,
            'formattedSecret' => $totp->formatSecretForManualEntry($secret),
            'qrCodeSvg' => $totp->qrCodeSvg($uri, 200),
        ]);
    }

    public function store(Request $request, TotpService $totp, TwoFactorSessionManager $twoFactorSession): RedirectResponse
    {
        $user = $twoFactorSession->resolvePendingUser($request);
        if ($user === null) {
            return redirect()
                ->route('login')
                ->withErrors(['email' => trans('auth.two_factor_expired')]);
        }

        if ($user->hasTwoFactorEnabled()) {
            return redirect()->route('two-factor.challenge');
        }

        $validated = $request->validate([
            'code' => ['required', 'string'],
        ]);

        $secret = $request->session()->get(TwoFactorSessionManager::SETUP_SECRET_KEY);
        if (! is_string($secret) || $secret === '') {
            return redirect()->route('two-factor.setup');
        }

        $timeSlice = $totp->verifyCode($secret, $validated['code']);
        if ($timeSlice === null) {
            return back()->withErrors(['code' => trans('auth.two_factor_invalid')]);
        }

        if (! $twoFactorSession->markTimeSliceAsUsed($user, $timeSlice)) {
            return back()->withErrors(['code' => trans('auth.two_factor_reused')]);
        }

        $plainRecoveryCodes = $totp->generateRecoveryCodes();

        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_recovery_codes' => $totp->hashRecoveryCodes($plainRecoveryCodes),
            'two_factor_confirmed_at' => now(),
        ])->save();

        $twoFactorSession->completeLogin($request, $user);
        $request->session()->put(TwoFactorSessionManager::RECOVERY_CODES_ONCE_KEY, $plainRecoveryCodes);

        return redirect()->route('two-factor.recovery-codes');
    }

    public function showRecoveryCodes(Request $request): View|RedirectResponse
    {
        $codes = $request->session()->get(TwoFactorSessionManager::RECOVERY_CODES_ONCE_KEY);
        if (! is_array($codes) || $codes === []) {
            $user = $request->user();

            return redirect()->route($user->must_change_password ? 'password.force.edit' : $user->homeRoute());
        }

        return view('auth.two-factor-recovery-codes', [
            'recoveryCodes' => $codes,
        ]);
    }

    public function acknowledgeRecoveryCodes(Request $request): RedirectResponse
    {
        $request->session()->forget(TwoFactorSessionManager::RECOVERY_CODES_ONCE_KEY);
        $user = $request->user();

        if ($user->must_change_password) {
            return redirect()->route('password.force.edit');
        }

        return redirect()->intended(route($user->homeRoute(), absolute: false));
    }
}
