<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\ConfirmablePasswordController;
use App\Http\Controllers\Auth\EmailVerificationNotificationController;
use App\Http\Controllers\Auth\EmailVerificationPromptController;
use App\Http\Controllers\Auth\ForcePasswordChangeController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\TwoFactorChallengeController;
use App\Http\Controllers\Auth\TwoFactorSetupController;
use App\Http\Controllers\Auth\VerifyEmailController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    // Sin registro público: las cuentas del personal las crea el Administrador del CAPS.

    Route::get('ingresar', [AuthenticatedSessionController::class, 'create'])
        ->name('login');

    Route::post('ingresar', [AuthenticatedSessionController::class, 'store'])
        ->middleware('throttle:auth-login');

    Route::get('login', fn () => redirect()->route('login', [], 301));

    Route::get('autenticacion/configurar', [TwoFactorSetupController::class, 'create'])
        ->name('two-factor.setup');

    Route::post('autenticacion/configurar', [TwoFactorSetupController::class, 'store'])
        ->middleware('throttle:auth-two-factor')
        ->name('two-factor.setup.store');

    Route::get('autenticacion/verificar', [TwoFactorChallengeController::class, 'create'])
        ->name('two-factor.challenge');

    Route::post('autenticacion/verificar', [TwoFactorChallengeController::class, 'store'])
        ->middleware('throttle:auth-two-factor')
        ->name('two-factor.challenge.store');

    Route::post('autenticacion/cancelar', [TwoFactorChallengeController::class, 'cancel'])
        ->name('two-factor.cancel');

    Route::get('recuperar-contrasena', [PasswordResetLinkController::class, 'create'])
        ->name('password.request');

    Route::post('recuperar-contrasena', [PasswordResetLinkController::class, 'store'])
        ->middleware('throttle:auth-password-reset')
        ->name('password.email');

    Route::get('forgot-password', fn () => redirect()->route('password.request', [], 301));

    Route::get('restablecer-contrasena/{token}', [NewPasswordController::class, 'create'])
        ->name('password.reset');

    Route::post('restablecer-contrasena', [NewPasswordController::class, 'store'])
        ->middleware('throttle:auth-password-reset')
        ->name('password.store');

    Route::get('reset-password/{token}', function (Request $request, string $token) {
        $params = array_filter([
            'token' => $token,
            'email' => $request->query('email'),
        ], static fn (mixed $value): bool => $value !== null && $value !== '');

        return redirect()->route('password.reset', $params, 301);
    });
});

Route::middleware('auth')->group(function () {
    Route::get('autenticacion/codigos-recuperacion', [TwoFactorSetupController::class, 'showRecoveryCodes'])
        ->name('two-factor.recovery-codes');

    Route::post('autenticacion/codigos-recuperacion/confirmar', [TwoFactorSetupController::class, 'acknowledgeRecoveryCodes'])
        ->name('two-factor.recovery-codes.acknowledge');

    Route::get('cambiar-contrasena', [ForcePasswordChangeController::class, 'create'])
        ->name('password.force.edit');

    Route::put('cambiar-contrasena', [ForcePasswordChangeController::class, 'update'])
        ->middleware('throttle:auth-password-update')
        ->name('password.force.update');

    Route::get('verificar-correo', EmailVerificationPromptController::class)
        ->name('verification.notice');

    Route::get('verify-email', fn () => redirect()->route('verification.notice', [], 301));

    Route::get('verificar-correo/{id}/{hash}', VerifyEmailController::class)
        ->middleware(['signed', 'throttle:6,1'])
        ->name('verification.verify');

    Route::post('correo/notificacion-verificacion', [EmailVerificationNotificationController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('verification.send');

    Route::get('confirmar-contrasena', [ConfirmablePasswordController::class, 'show'])
        ->name('password.confirm');

    Route::post('confirmar-contrasena', [ConfirmablePasswordController::class, 'store'])
        ->middleware('throttle:auth-password-confirm');

    Route::get('confirm-password', fn () => redirect()->route('password.confirm', [], 301));

    Route::post('salir', [AuthenticatedSessionController::class, 'destroy'])
        ->name('logout');
});
