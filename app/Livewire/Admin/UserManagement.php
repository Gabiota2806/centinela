<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Gestión centralizada de cuentas del personal del CAPS (exclusiva del rol Administrador).
 * Soporta alta con rol y clave temporal, edición de rol, restablecimiento de clave/2FA y
 * baja lógica (sin borrado físico para preservar trazabilidad médico-legal).
 */
class UserManagement extends Component
{
    use WithPagination;

    public string $search = '';

    public string $roleFilter = 'all';

    public string $statusFilter = 'all';

    public ?string $statusMessage = null;

    public string $statusType = 'success';

    // Modal de alta de integrante
    public bool $showCreateModal = false;

    public string $createName = '';

    public string $createEmail = '';

    public string $createRole = UserRole::ADMISSION->value;

    public string $createPassword = '';

    public string $createPasswordConfirmation = '';

    public bool $createMustChangePassword = true;

    // Modal de edición de datos y rol
    public bool $showEditModal = false;

    public ?int $editingUserId = null;

    public string $editName = '';

    public string $editEmail = '';

    public string $editRole = UserRole::ADMISSION->value;

    // Modal de restablecimiento de contraseña
    public bool $showResetPasswordModal = false;

    public ?int $resetPasswordUserId = null;

    public string $resetPasswordUserName = '';

    public string $newPassword = '';

    public string $newPasswordConfirmation = '';

    public bool $forcePasswordChange = true;

    // Modal de confirmación (desactivar / reactivar / reiniciar 2FA)
    public ?string $confirmAction = null;

    public ?int $confirmUserId = null;

    public string $confirmUserName = '';

    public ?string $generatedTemporaryPassword = null;

    public function mount(): void
    {
        $this->authorize('manage-users');
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingRoleFilter(): void
    {
        $this->resetPage();
    }

    public function updatingStatusFilter(): void
    {
        $this->resetPage();
    }

    public function openCreateModal(): void
    {
        $this->authorize('manage-users');

        $this->reset([
            'createName',
            'createEmail',
            'createPassword',
            'createPasswordConfirmation',
            'generatedTemporaryPassword',
        ]);
        $this->createRole = UserRole::ADMISSION->value;
        $this->createMustChangePassword = true;
        $this->resetValidation();
        $this->showCreateModal = true;
    }

    public function closeCreateModal(): void
    {
        $this->showCreateModal = false;
        $this->generatedTemporaryPassword = null;
        $this->resetValidation();
    }

    public function generateTemporaryPassword(string $target = 'create'): void
    {
        $this->authorize('manage-users');

        $password = $this->buildTemporaryPassword();
        $this->generatedTemporaryPassword = $password;

        if ($target === 'reset') {
            $this->newPassword = $password;
            $this->newPasswordConfirmation = $password;

            return;
        }

        $this->createPassword = $password;
        $this->createPasswordConfirmation = $password;
    }

    public function createUser(): void
    {
        $this->authorize('manage-users');

        $this->createName = trim($this->createName);
        $this->createEmail = Str::lower(trim($this->createEmail));

        $validated = $this->validate([
            'createName' => ['required', 'string', 'min:3', 'max:120'],
            'createEmail' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')],
            'createRole' => ['required', Rule::enum(UserRole::class)],
            'createPassword' => ['required', 'string', Password::defaults(), 'same:createPasswordConfirmation'],
            'createPasswordConfirmation' => ['required', 'string'],
        ], [
            'createName.required' => 'Ingresá el nombre completo del integrante.',
            'createName.min' => 'El nombre debe tener al menos 3 caracteres.',
            'createEmail.required' => 'Ingresá el correo electrónico institucional.',
            'createEmail.email' => 'Ingresá un correo electrónico válido.',
            'createEmail.unique' => 'Ya existe una cuenta registrada con ese correo electrónico.',
            'createRole.required' => 'Seleccioná un rol para el integrante.',
            'createPassword.required' => 'Definí una contraseña temporal inicial.',
            'createPassword.same' => 'La confirmación de contraseña no coincide.',
            'createPasswordConfirmation.required' => 'Confirmá la contraseña temporal.',
        ]);

        $created = User::query()->create([
            'name' => $validated['createName'],
            'email' => $validated['createEmail'],
            'role' => UserRole::from($validated['createRole']),
            'password' => Hash::make($validated['createPassword']),
            'must_change_password' => $this->createMustChangePassword,
        ]);

        $created->forceFill(['email_verified_at' => now()])->save();

        Log::info('staff.user_created', [
            'actor_id' => Auth::id(),
            'target_user_id' => $created->id,
            'role' => $created->role->value,
        ]);

        $this->showCreateModal = false;
        $this->reset(['createName', 'createEmail', 'createPassword', 'createPasswordConfirmation', 'generatedTemporaryPassword']);
        $this->clearComputedCaches();

        $this->statusType = 'success';
        $this->statusMessage = "Cuenta de «{$created->name}» ({$created->role->label()}) creada correctamente. En su primer ingreso configurará el 2FA obligatorio.";
    }

    public function openEditModal(int $userId): void
    {
        $this->authorize('manage-users');

        $user = User::query()->findOrFail($userId);

        $this->editingUserId = $user->id;
        $this->editName = $user->name;
        $this->editEmail = $user->email;
        $this->editRole = $user->role->value;
        $this->resetValidation();
        $this->showEditModal = true;
    }

    public function closeEditModal(): void
    {
        $this->showEditModal = false;
        $this->editingUserId = null;
        $this->resetValidation();
    }

    public function updateUser(): void
    {
        $this->authorize('manage-users');

        $user = User::query()->findOrFail($this->editingUserId);

        $this->editName = trim($this->editName);
        $this->editEmail = Str::lower(trim($this->editEmail));

        $validated = $this->validate([
            'editName' => ['required', 'string', 'min:3', 'max:120'],
            'editEmail' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'editRole' => ['required', Rule::enum(UserRole::class)],
        ], [
            'editName.required' => 'Ingresá el nombre completo del integrante.',
            'editName.min' => 'El nombre debe tener al menos 3 caracteres.',
            'editEmail.required' => 'Ingresá el correo electrónico institucional.',
            'editEmail.email' => 'Ingresá un correo electrónico válido.',
            'editEmail.unique' => 'Ya existe otra cuenta con ese correo electrónico.',
            'editRole.required' => 'Seleccioná un rol válido.',
        ]);

        $newRole = UserRole::from($validated['editRole']);

        if ($user->id === Auth::id() && $newRole !== UserRole::ADMIN) {
            $this->addError('editRole', 'No podés quitarte tu propio rol de Administrador del Sistema.');

            return;
        }

        if ($user->isAdmin() && $newRole !== UserRole::ADMIN && $user->isActive() && $this->activeAdminCount() <= 1) {
            $this->addError('editRole', 'Debe permanecer al menos un Administrador del Sistema activo.');

            return;
        }

        $user->update([
            'name' => $validated['editName'],
            'email' => $validated['editEmail'],
            'role' => $newRole,
        ]);

        Log::info('staff.user_updated', [
            'actor_id' => Auth::id(),
            'target_user_id' => $user->id,
            'role' => $user->role->value,
        ]);

        $this->showEditModal = false;
        $this->editingUserId = null;
        $this->clearComputedCaches();

        $this->statusType = 'success';
        $this->statusMessage = "Datos y rol de «{$user->name}» actualizados correctamente.";
    }

    public function openResetPasswordModal(int $userId): void
    {
        $this->authorize('manage-users');

        $user = User::query()->findOrFail($userId);

        $this->resetPasswordUserId = $user->id;
        $this->resetPasswordUserName = $user->name;
        $this->newPassword = '';
        $this->newPasswordConfirmation = '';
        $this->generatedTemporaryPassword = null;
        $this->forcePasswordChange = true;
        $this->resetValidation();
        $this->showResetPasswordModal = true;
    }

    public function closeResetPasswordModal(): void
    {
        $this->showResetPasswordModal = false;
        $this->resetPasswordUserId = null;
        $this->reset(['newPassword', 'newPasswordConfirmation', 'resetPasswordUserName', 'generatedTemporaryPassword']);
        $this->resetValidation();
    }

    public function resetUserPassword(): void
    {
        $this->authorize('manage-users');

        $user = User::query()->findOrFail($this->resetPasswordUserId);

        $validated = $this->validate([
            'newPassword' => ['required', 'string', Password::defaults(), 'same:newPasswordConfirmation'],
            'newPasswordConfirmation' => ['required', 'string'],
        ], [
            'newPassword.required' => 'Ingresá la nueva contraseña temporal.',
            'newPassword.same' => 'La confirmación de contraseña no coincide.',
            'newPasswordConfirmation.required' => 'Confirmá la nueva contraseña.',
        ]);

        $user->forceFill([
            'password' => Hash::make($validated['newPassword']),
            'must_change_password' => $this->forcePasswordChange,
            'remember_token' => Str::random(60),
        ])->save();

        if ($user->id !== Auth::id()) {
            $this->revokeUserSessions($user);
        }

        Log::info('staff.password_reset', [
            'actor_id' => Auth::id(),
            'target_user_id' => $user->id,
            'must_change_password' => $this->forcePasswordChange,
        ]);

        $this->showResetPasswordModal = false;
        $this->resetPasswordUserId = null;
        $this->reset(['newPassword', 'newPasswordConfirmation', 'resetPasswordUserName', 'generatedTemporaryPassword']);
        $this->clearComputedCaches();

        $this->statusType = 'success';
        $this->statusMessage = "Contraseña de «{$user->name}» restablecida correctamente."
            .($this->forcePasswordChange ? ' Deberá elegir una clave personal al volver a ingresar.' : '');
    }

    public function promptAction(string $action, int $userId): void
    {
        $this->authorize('manage-users');

        if (! in_array($action, ['deactivate', 'reactivate', 'reset_2fa'], true)) {
            return;
        }

        $user = User::query()->findOrFail($userId);

        $this->confirmAction = $action;
        $this->confirmUserId = $user->id;
        $this->confirmUserName = $user->name;
    }

    public function cancelConfirmAction(): void
    {
        $this->confirmAction = null;
        $this->confirmUserId = null;
        $this->confirmUserName = '';
    }

    public function executeConfirmAction(): void
    {
        $this->authorize('manage-users');

        if ($this->confirmAction === null || $this->confirmUserId === null) {
            return;
        }

        $user = User::query()->findOrFail($this->confirmUserId);
        $action = $this->confirmAction;
        $this->cancelConfirmAction();

        match ($action) {
            'deactivate' => $this->deactivateUser($user),
            'reactivate' => $this->reactivateUser($user),
            'reset_2fa' => $this->resetUserTwoFactor($user),
            default => null,
        };
    }

    /**
     * @return LengthAwarePaginator<int, User>
     */
    #[Computed]
    public function users(): LengthAwarePaginator
    {
        $search = Str::lower(trim($this->search));

        return User::query()
            ->when($search !== '', function ($query) use ($search): void {
                $pattern = '%'.$search.'%';
                $query->where(function ($subQuery) use ($pattern): void {
                    $subQuery
                        ->whereRaw('LOWER(name) LIKE ?', [$pattern])
                        ->orWhereRaw('LOWER(email) LIKE ?', [$pattern]);
                });
            })
            ->when(
                $this->roleFilter !== 'all' && UserRole::tryFrom($this->roleFilter) !== null,
                fn ($query) => $query->where('role', $this->roleFilter),
            )
            ->when($this->statusFilter === 'active', fn ($query) => $query->whereNull('deactivated_at'))
            ->when($this->statusFilter === 'inactive', fn ($query) => $query->whereNotNull('deactivated_at'))
            ->orderByRaw('CASE WHEN deactivated_at IS NULL THEN 0 ELSE 1 END ASC')
            ->orderBy('name')
            ->paginate(12);
    }

    /**
     * @return array{total: int, active: int, with_two_factor: int, deactivated: int}
     */
    #[Computed]
    public function stats(): array
    {
        return [
            'total' => User::query()->count(),
            'active' => User::query()->whereNull('deactivated_at')->count(),
            'with_two_factor' => User::query()->whereNotNull('two_factor_confirmed_at')->count(),
            'deactivated' => User::query()->whereNotNull('deactivated_at')->count(),
        ];
    }

    /**
     * @return list<UserRole>
     */
    #[Computed]
    public function roles(): array
    {
        return UserRole::cases();
    }

    public function render(): View
    {
        return view('livewire.admin.user-management');
    }

    private function deactivateUser(User $user): void
    {
        if ($user->id === Auth::id()) {
            $this->statusType = 'warning';
            $this->statusMessage = 'No podés desactivar tu propia cuenta de Administrador.';

            return;
        }

        if ($user->isAdmin() && $user->isActive() && $this->activeAdminCount() <= 1) {
            $this->statusType = 'warning';
            $this->statusMessage = 'Debe permanecer al menos un Administrador del Sistema activo.';

            return;
        }

        $user->forceFill([
            'deactivated_at' => now(),
            'remember_token' => Str::random(60),
        ])->save();

        $this->revokeUserSessions($user);

        Log::info('staff.user_deactivated', [
            'actor_id' => Auth::id(),
            'target_user_id' => $user->id,
        ]);

        $this->clearComputedCaches();
        $this->statusType = 'success';
        $this->statusMessage = "Cuenta de «{$user->name}» desactivada. Sus sesiones activas fueron cerradas y se preserva su historial clínico de auditoría.";
    }

    private function reactivateUser(User $user): void
    {
        $user->forceFill([
            'deactivated_at' => null,
        ])->save();

        Log::info('staff.user_reactivated', [
            'actor_id' => Auth::id(),
            'target_user_id' => $user->id,
        ]);

        $this->clearComputedCaches();
        $this->statusType = 'success';
        $this->statusMessage = "Cuenta de «{$user->name}» reactivada correctamente.";
    }

    private function resetUserTwoFactor(User $user): void
    {
        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();

        if ($user->id !== Auth::id()) {
            $this->revokeUserSessions($user);
        }

        Log::info('staff.two_factor_reset', [
            'actor_id' => Auth::id(),
            'target_user_id' => $user->id,
        ]);

        $this->clearComputedCaches();
        $this->statusType = 'success';
        $this->statusMessage = "Verificación en dos pasos de «{$user->name}» reiniciada. Deberá escanear un nuevo código QR en su próximo ingreso.";
    }

    private function revokeUserSessions(User $user): void
    {
        if (config('session.driver') === 'database') {
            DB::table((string) config('session.table', 'sessions'))
                ->where('user_id', $user->id)
                ->delete();
        }
    }

    private function activeAdminCount(): int
    {
        return User::query()
            ->active()
            ->where('role', UserRole::ADMIN->value)
            ->count();
    }

    private function clearComputedCaches(): void
    {
        unset($this->users, $this->stats);
    }

    private function buildTemporaryPassword(): string
    {
        $upper = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
        $lower = 'abcdefghijkmnopqrstuvwxyz';
        $digits = '23456789';
        $symbols = '!@#$%&*';
        $all = $upper.$lower.$digits.$symbols;

        $chars = [
            $upper[random_int(0, strlen($upper) - 1)],
            $lower[random_int(0, strlen($lower) - 1)],
            $digits[random_int(0, strlen($digits) - 1)],
            $symbols[random_int(0, strlen($symbols) - 1)],
        ];

        for ($i = 0; $i < 8; $i++) {
            $chars[] = $all[random_int(0, strlen($all) - 1)];
        }

        for ($i = count($chars) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]];
        }

        return implode('', $chars);
    }
}
