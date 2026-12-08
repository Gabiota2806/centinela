<?php

use App\Models\Triage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', function (Request $request) {
    if ($request->user() !== null) {
        return redirect()->route($request->user()->homeRoute());
    }

    return redirect()->route('login');
});

// Pantalla pública de sala de espera para TV/monitor del CAPS (cero PII · Ley N° 25.326).
Route::view('/sala-de-espera', 'waiting-room.index')->name('waiting-room');

Route::get('/inicio', function () {
    return view('dashboard');
})->middleware(['auth', 'verified'])->name('dashboard');

Route::get('/dashboard', fn () => redirect()->route('dashboard', [], 301))
    ->middleware(['auth', 'verified']);

// CEN-15: pantallas mínimas de cada módulo para la redirección por rol y el control
// de acceso. Su funcionalidad llega en los Sprints 3 y 4 (docs/specs/auth/spec.md §4).
Route::middleware(['auth', 'verified'])->group(function () {
    // CEN-73: padrón y buscador de pacientes del CAPS (docs/specs/pacientes/spec.md RF-PAC-08).
    Route::view('/pacientes', 'patients.index')
        ->middleware('can:access-admission')->name('patients.index');

    // CEN-34: alta de pacientes (docs/specs/pacientes/spec.md).
    Route::view('/pacientes/nuevo', 'patients.create')
        ->middleware('can:access-admission')->name('patients.create');

    Route::get('/triage', fn () => view('triage.index'))
        ->middleware('can:access-triage')
        ->name('triage.index');

    // CEN-42: cola médica en tiempo real (docs/specs/consultas/spec.md).
    Route::view('/consultas', 'consultations.index')
        ->middleware('can:access-doctor')->name('consultations.index');

    // CEN-47: consultorio y cierre con diagnóstico presuntivo.
    Route::get('/consultas/{triage}', fn (Triage $triage) => view('consultations.show', ['triage' => $triage]))
        ->middleware('can:access-doctor')->name('consultations.show');

    // CEN-50: panel de configuración de parámetros epidemiológicos (docs/specs/geo/spec.md).
    Route::view('/epidemiologia/configuracion', 'epidemiology.settings')
        ->middleware('can:access-epidemiology')
        ->name('epidemiology.settings');

    // Gestión de personal del CAPS (exclusiva del rol Administrador del Sistema).
    Route::view('/personal', 'users.index')
        ->middleware('can:manage-users')
        ->name('users.index');
});

require __DIR__.'/auth.php';
