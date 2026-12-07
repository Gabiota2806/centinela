<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\ConfirmablePasswordController;
use App\Http\Controllers\Auth\EmailVerificationNotificationController;
use App\Http\Controllers\Auth\EmailVerificationPromptController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\VerifyEmailController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    // Sin registro público: las cuentas del personal las crea el CAPS (seeders),
    // ver docs/compliance/ley_25326_audit.md (hallazgo de registro abierto).

    Route::get('ingresar', [AuthenticatedSessionController::class, 'create'])
        ->name('login');

    Route::post('ingresar', [AuthenticatedSessionController::class, 'store'])
        ->middleware('throttle:auth-login');

    Route::get('login', fn () => redirect()->route('login', [], 301));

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

    Route::put('contrasena', [PasswordController::class, 'update'])
        ->middleware('throttle:auth-password-update')
        ->name('password.update');

    Route::post('salir', [AuthenticatedSessionController::class, 'destroy'])
        ->name('logout');
});
