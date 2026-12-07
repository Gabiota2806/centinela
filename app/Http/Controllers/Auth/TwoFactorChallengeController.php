<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\TotpService;
use App\Services\Auth\TwoFactorSessionManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TwoFactorChallengeController extends Controller
{
    public function create(Request $request, TwoFactorSessionManager $twoFactorSession): View|RedirectResponse
    {
        $user = $twoFactorSession->resolvePendingUser($request);
        if ($user === null) {
            return redirect()
                ->route('login')
                ->withErrors(['email' => trans('auth.two_factor_expired')]);
        }

        if (! $user->hasTwoFactorEnabled()) {
            return redirect()->route('two-factor.setup');
        }

        return view('auth.two-factor-challenge', [
            'userEmail' => $user->email,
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

        if (! $user->hasTwoFactorEnabled()) {
            return redirect()->route('two-factor.setup');
        }

        if ($request->filled('recovery_code')) {
            $storedHashes = is_array($user->two_factor_recovery_codes) ? $user->two_factor_recovery_codes : [];
            $remaining = $totp->consumeRecoveryCode($storedHashes, (string) $request->input('recovery_code'));

            if ($remaining === null) {
                return back()
                    ->withInput(['use_recovery' => '1'])
                    ->withErrors(['recovery_code' => trans('auth.two_factor_recovery_invalid')]);
            }

            $user->forceFill([
                'two_factor_recovery_codes' => $remaining,
            ])->save();
        } else {
            $validated = $request->validate([
                'code' => ['required', 'string'],
            ]);

            $timeSlice = $totp->verifyCode((string) $user->two_factor_secret, $validated['code']);
            if ($timeSlice === null) {
                return back()->withErrors(['code' => trans('auth.two_factor_invalid')]);
            }

            if (! $twoFactorSession->markTimeSliceAsUsed($user, $timeSlice)) {
                return back()->withErrors(['code' => trans('auth.two_factor_reused')]);
            }
        }

        $twoFactorSession->completeLogin($request, $user);

        if ($user->must_change_password) {
            return redirect()->route('password.force.edit');
        }

        return redirect()->intended(route($user->homeRoute(), absolute: false));
    }

    public function cancel(Request $request, TwoFactorSessionManager $twoFactorSession): RedirectResponse
    {
        $twoFactorSession->clear($request);

        return redirect()->route('login');
    }
}
