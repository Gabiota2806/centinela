<div class="space-y-6">
    @if ($statusMessage)
        @php
            $bannerClasses = match ($statusType) {
                'warning' => 'border-warn/40 bg-warn/10 text-warn',
                default => 'border-ok/30 bg-ok/10 text-ok',
            };
            $bannerIcon = match ($statusType) {
                'warning' => 'exclamation-triangle',
                default => 'check-circle',
            };
        @endphp
        <div role="status" class="flex items-start justify-between gap-3 rounded-2xl border px-5 py-4 {{ $bannerClasses }}">
            <div class="flex items-start gap-3">
                <x-icon :name="$bannerIcon" class="w-5 h-5 shrink-0 mt-0.5" />
                <p class="text-sm font-semibold">{{ $statusMessage }}</p>
            </div>
            <button
                type="button"
                wire:click="$set('statusMessage', null)"
                aria-label="Cerrar notificación"
                class="rounded-lg p-1 hover:bg-black/5 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-turquesa"
            >
                <x-icon name="x-mark" class="w-4 h-4" />
            </button>
        </div>
    @endif

    {{-- Indicadores rápidos --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white rounded-2xl border border-line shadow-card p-4">
            <p class="text-xs font-semibold uppercase tracking-wide text-ink-muted">Total cuentas</p>
            <p class="mt-1 text-2xl font-extrabold text-ink">{{ $this->stats['total'] }}</p>
        </div>
        <div class="bg-white rounded-2xl border border-line shadow-card p-4">
            <p class="text-xs font-semibold uppercase tracking-wide text-ink-muted">Activas</p>
            <p class="mt-1 text-2xl font-extrabold text-ok">{{ $this->stats['active'] }}</p>
        </div>
        <div class="bg-white rounded-2xl border border-line shadow-card p-4">
            <p class="text-xs font-semibold uppercase tracking-wide text-ink-muted">Con 2FA activo</p>
            <p class="mt-1 text-2xl font-extrabold text-brand-petroleo">{{ $this->stats['with_two_factor'] }}</p>
        </div>
        <div class="bg-white rounded-2xl border border-line shadow-card p-4">
            <p class="text-xs font-semibold uppercase tracking-wide text-ink-muted">Desactivadas</p>
            <p class="mt-1 text-2xl font-extrabold text-ink-muted">{{ $this->stats['deactivated'] }}</p>
        </div>
    </div>

    {{-- Barra de búsqueda, filtros y alta --}}
    <div class="bg-white rounded-2xl border border-line shadow-card p-4 sm:p-5">
        <div class="flex flex-col lg:flex-row lg:items-center gap-3">
            <div class="relative flex-1">
                <span class="pointer-events-none absolute inset-y-0 start-0 flex items-center ps-3 text-ink-muted">
                    <x-icon name="magnifying-glass" class="w-4 h-4" />
                </span>
                <input
                    type="search"
                    wire:model.live.debounce.300ms="search"
                    placeholder="Buscar por nombre o correo electrónico..."
                    aria-label="Buscar integrante por nombre o correo"
                    class="w-full h-11 rounded-lg border-line ps-9 text-sm text-ink placeholder:text-ink-subtle focus:border-brand-turquesa focus:ring-brand-turquesa"
                >
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:flex items-center gap-3">
                <select
                    wire:model.live="roleFilter"
                    aria-label="Filtrar por rol"
                    class="h-11 rounded-lg border-line text-sm text-ink focus:border-brand-turquesa focus:ring-brand-turquesa"
                >
                    <option value="all">Todos los roles</option>
                    @foreach ($this->roles as $roleOption)
                        <option value="{{ $roleOption->value }}">{{ $roleOption->label() }}</option>
                    @endforeach
                </select>

                <select
                    wire:model.live="statusFilter"
                    aria-label="Filtrar por estado"
                    class="h-11 rounded-lg border-line text-sm text-ink focus:border-brand-turquesa focus:ring-brand-turquesa"
                >
                    <option value="all">Todos los estados</option>
                    <option value="active">Activos</option>
                    <option value="inactive">Desactivados</option>
                </select>

                <x-primary-button type="button" wire:click="openCreateModal" class="h-11 whitespace-nowrap">
                    <x-icon name="user-plus" class="w-4 h-4" />
                    Nuevo integrante
                </x-primary-button>
            </div>
        </div>
    </div>

    {{-- Tabla de personal --}}
    <div class="bg-white rounded-2xl border border-line shadow-card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-line">
                <thead class="bg-canvas">
                    <tr>
                        <th scope="col" class="px-5 py-3.5 text-left text-xs font-bold uppercase tracking-wide text-ink-muted">Integrante</th>
                        <th scope="col" class="px-5 py-3.5 text-left text-xs font-bold uppercase tracking-wide text-ink-muted">Rol asignado</th>
                        <th scope="col" class="px-5 py-3.5 text-left text-xs font-bold uppercase tracking-wide text-ink-muted">Seguridad 2FA</th>
                        <th scope="col" class="px-5 py-3.5 text-left text-xs font-bold uppercase tracking-wide text-ink-muted">Estado</th>
                        <th scope="col" class="px-5 py-3.5 text-right text-xs font-bold uppercase tracking-wide text-ink-muted">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line bg-white">
                    @forelse ($this->users as $staff)
                        @php
                            $isSelf = $staff->id === Auth::id();
                            $isActive = $staff->isActive();
                            $has2fa = $staff->hasTwoFactorEnabled();
                        @endphp
                        <tr wire:key="staff-row-{{ $staff->id }}" @class(['bg-canvas/60' => ! $isActive])>
                            <td class="px-5 py-4 align-middle">
                                <div class="flex items-center gap-3">
                                    <span class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-brand-50 text-xs font-bold text-brand-petroleo">
                                        {{ collect(explode(' ', $staff->name))->filter()->take(2)->map(fn ($p) => mb_substr($p, 0, 1))->implode('') }}
                                    </span>
                                    <div class="min-w-0">
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <p class="text-sm font-bold text-ink truncate">{{ $staff->name }}</p>
                                            @if ($isSelf)
                                                <span class="inline-flex items-center rounded-full bg-brand-50 px-2 py-0.5 text-[11px] font-semibold text-brand-petroleo">
                                                    Tu cuenta
                                                </span>
                                            @endif
                                            @if ($staff->must_change_password)
                                                <span class="inline-flex items-center rounded-full bg-warn/15 px-2 py-0.5 text-[11px] font-semibold text-warn">
                                                    Clave temporal
                                                </span>
                                            @endif
                                        </div>
                                        <p class="text-xs text-ink-muted truncate">{{ $staff->email }}</p>
                                    </div>
                                </div>
                            </td>
                            <td class="px-5 py-4 align-middle whitespace-nowrap">
                                <span class="inline-flex items-center rounded-full border border-line bg-canvas px-2.5 py-1 text-xs font-semibold text-ink">
                                    {{ $staff->role->label() }}
                                </span>
                            </td>
                            <td class="px-5 py-4 align-middle whitespace-nowrap">
                                @if ($has2fa)
                                    <span class="inline-flex items-center gap-1 rounded-full bg-ok/10 px-2.5 py-1 text-xs font-semibold text-ok">
                                        <x-icon name="shield-check" class="w-3.5 h-3.5" />
                                        Activo
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1 rounded-full bg-warn/15 px-2.5 py-1 text-xs font-semibold text-warn">
                                        <x-icon name="clock" class="w-3.5 h-3.5" />
                                        Pendiente
                                    </span>
                                @endif
                            </td>
                            <td class="px-5 py-4 align-middle whitespace-nowrap">
                                @if ($isActive)
                                    <span class="inline-flex items-center gap-1 rounded-full bg-ok/10 px-2.5 py-1 text-xs font-semibold text-ok">
                                        <x-icon name="check-circle" class="w-3.5 h-3.5" />
                                        Activo
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1 rounded-full bg-danger/10 px-2.5 py-1 text-xs font-semibold text-danger">
                                        <x-icon name="no-symbol" class="w-3.5 h-3.5" />
                                        Desactivado
                                    </span>
                                @endif
                            </td>
                            <td class="px-5 py-4 align-middle whitespace-nowrap text-right">
                                <div class="inline-flex items-center justify-end gap-1.5">
                                    <button
                                        type="button"
                                        wire:click="openEditModal({{ $staff->id }})"
                                        title="Editar datos y rol"
                                        class="inline-flex items-center gap-1 rounded-lg border border-line bg-white px-2.5 py-1.5 text-xs font-semibold text-ink hover:bg-canvas focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-turquesa"
                                    >
                                        <x-icon name="pencil-square" class="w-3.5 h-3.5 text-brand-petroleo" />
                                        Editar
                                    </button>

                                    <button
                                        type="button"
                                        wire:click="openResetPasswordModal({{ $staff->id }})"
                                        title="Restablecer contraseña"
                                        class="inline-flex items-center gap-1 rounded-lg border border-line bg-white px-2.5 py-1.5 text-xs font-semibold text-ink hover:bg-canvas focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-turquesa"
                                    >
                                        <x-icon name="key" class="w-3.5 h-3.5 text-brand-petroleo" />
                                        Clave
                                    </button>

                                    @if ($has2fa)
                                        <button
                                            type="button"
                                            wire:click="promptAction('reset_2fa', {{ $staff->id }})"
                                            title="Reiniciar 2FA"
                                            class="inline-flex items-center gap-1 rounded-lg border border-line bg-white px-2.5 py-1.5 text-xs font-semibold text-ink hover:bg-canvas focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-turquesa"
                                        >
                                            <x-icon name="shield-exclamation" class="w-3.5 h-3.5 text-warn" />
                                            Reiniciar 2FA
                                        </button>
                                    @endif

                                    @if ($isActive)
                                        @if (! $isSelf)
                                            <button
                                                type="button"
                                                wire:click="promptAction('deactivate', {{ $staff->id }})"
                                                title="Desactivar cuenta"
                                                class="inline-flex items-center gap-1 rounded-lg border border-danger/30 bg-danger/5 px-2.5 py-1.5 text-xs font-semibold text-danger hover:bg-danger/10 focus:outline-none focus-visible:ring-2 focus-visible:ring-danger"
                                            >
                                                <x-icon name="no-symbol" class="w-3.5 h-3.5" />
                                                Desactivar
                                            </button>
                                        @endif
                                    @else
                                        <button
                                            type="button"
                                            wire:click="promptAction('reactivate', {{ $staff->id }})"
                                            title="Reactivar cuenta"
                                            class="inline-flex items-center gap-1 rounded-lg border border-ok/30 bg-ok/10 px-2.5 py-1.5 text-xs font-semibold text-ok hover:bg-ok/20 focus:outline-none focus-visible:ring-2 focus-visible:ring-ok"
                                        >
                                            <x-icon name="check-circle" class="w-3.5 h-3.5" />
                                            Reactivar
                                        </button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-5 py-10 text-center text-sm text-ink-muted">
                                No se encontraron integrantes con los filtros aplicados.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($this->users->hasPages())
            <div class="border-t border-line px-5 py-3">
                {{ $this->users->links() }}
            </div>
        @endif
    </div>

    {{-- Modal: Crear integrante --}}
    @if ($showCreateModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-brand-noche/50 p-4" role="dialog" aria-modal="true" aria-labelledby="modal-create-staff-title">
            <div class="w-full max-w-lg rounded-2xl border border-line bg-white shadow-xl overflow-hidden">
                <div class="flex items-center justify-between border-b border-line px-6 py-4">
                    <div class="flex items-center gap-2.5">
                        <span class="inline-flex h-9 w-9 items-center justify-center rounded-xl bg-brand-50 text-brand-petroleo">
                            <x-icon name="user-plus" class="w-5 h-5" />
                        </span>
                        <div>
                            <h2 id="modal-create-staff-title" class="text-base font-bold text-ink">Alta de nuevo integrante</h2>
                            <p class="text-xs text-ink-muted">Al primer ingreso deberá activar su verificación 2FA.</p>
                        </div>
                    </div>
                    <button type="button" wire:click="closeCreateModal" aria-label="Cerrar" class="rounded-lg p-1.5 text-ink-muted hover:bg-canvas">
                        <x-icon name="x-mark" class="w-5 h-5" />
                    </button>
                </div>

                <form wire:submit="createUser" class="p-6 space-y-4">
                    <div>
                        <x-input-label for="createName" value="Nombre y apellido *" />
                        <x-text-input id="createName" type="text" wire:model="createName" class="mt-1.5 block w-full" placeholder="Ej.: Dra. Ana López" required />
                        <x-input-error :messages="$errors->get('createName')" class="mt-1.5" />
                    </div>

                    <div>
                        <x-input-label for="createEmail" value="Correo electrónico *" />
                        <x-text-input id="createEmail" type="email" wire:model="createEmail" class="mt-1.5 block w-full" placeholder="ana.lopez@centinela.local" required />
                        <x-input-error :messages="$errors->get('createEmail')" class="mt-1.5" />
                    </div>

                    <div>
                        <x-input-label for="createRole" value="Rol operativo *" />
                        <select id="createRole" wire:model="createRole" class="mt-1.5 block w-full h-11 rounded-lg border-line text-sm text-ink focus:border-brand-turquesa focus:ring-brand-turquesa">
                            @foreach ($this->roles as $roleOption)
                                <option value="{{ $roleOption->value }}">{{ $roleOption->label() }}</option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('createRole')" class="mt-1.5" />
                    </div>

                    <div class="pt-2 border-t border-line">
                        <div class="flex items-center justify-between gap-2">
                            <x-input-label for="createPassword" value="Contraseña inicial *" />
                            <button
                                type="button"
                                wire:click="generateTemporaryPassword('create')"
                                class="text-xs font-semibold text-brand-turquesa hover:text-brand-petroleo focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-turquesa rounded"
                            >
                                Generar clave temporal
                            </button>
                        </div>
                        <x-password-input id="createPassword" wire:model="createPassword" required autocomplete="new-password" />
                        <x-input-error :messages="$errors->get('createPassword')" class="mt-1.5" />
                    </div>

                    <div>
                        <x-input-label for="createPasswordConfirmation" value="Confirmar contraseña *" />
                        <x-password-input id="createPasswordConfirmation" wire:model="createPasswordConfirmation" required autocomplete="new-password" />
                        <x-input-error :messages="$errors->get('createPasswordConfirmation')" class="mt-1.5" />
                    </div>

                    @if ($generatedTemporaryPassword)
                        <div class="rounded-xl border border-brand-turquesa/30 bg-brand-50 px-3.5 py-2.5 flex items-center justify-between gap-2 text-xs text-brand-petroleo">
                            <span class="truncate">
                                Clave temporal generada: <code class="font-mono font-bold select-all">{{ $generatedTemporaryPassword }}</code>
                            </span>
                            <button
                                type="button"
                                data-copy-text="{{ $generatedTemporaryPassword }}"
                                data-copy-feedback="Copiada"
                                class="shrink-0 rounded-lg border border-brand-turquesa/30 bg-white px-2.5 py-1 font-semibold text-brand-petroleo hover:bg-canvas"
                            >
                                Copiar
                            </button>
                        </div>
                    @endif

                    <label class="flex items-center gap-2.5 text-sm text-ink">
                        <input type="checkbox" wire:model="createMustChangePassword" class="rounded border-line text-brand-petroleo focus:ring-brand-turquesa">
                        <span>Exigir cambio de contraseña en el primer ingreso</span>
                    </label>

                    <div class="flex items-center justify-end gap-2.5 pt-4 border-t border-line">
                        <x-secondary-button type="button" wire:click="closeCreateModal">Cancelar</x-secondary-button>
                        <x-primary-button type="submit" wire:loading.attr="disabled" wire:target="createUser">
                            <x-icon name="check" class="w-4 h-4" />
                            Crear cuenta
                        </x-primary-button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- Modal: Editar datos y rol --}}
    @if ($showEditModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-brand-noche/50 p-4" role="dialog" aria-modal="true" aria-labelledby="modal-edit-staff-title">
            <div class="w-full max-w-lg rounded-2xl border border-line bg-white shadow-xl overflow-hidden">
                <div class="flex items-center justify-between border-b border-line px-6 py-4">
                    <div class="flex items-center gap-2.5">
                        <span class="inline-flex h-9 w-9 items-center justify-center rounded-xl bg-brand-50 text-brand-petroleo">
                            <x-icon name="pencil-square" class="w-5 h-5" />
                        </span>
                        <h2 id="modal-edit-staff-title" class="text-base font-bold text-ink">Editar integrante</h2>
                    </div>
                    <button type="button" wire:click="closeEditModal" aria-label="Cerrar" class="rounded-lg p-1.5 text-ink-muted hover:bg-canvas">
                        <x-icon name="x-mark" class="w-5 h-5" />
                    </button>
                </div>

                <form wire:submit="updateUser" class="p-6 space-y-4">
                    <div>
                        <x-input-label for="editName" value="Nombre y apellido *" />
                        <x-text-input id="editName" type="text" wire:model="editName" class="mt-1.5 block w-full" required />
                        <x-input-error :messages="$errors->get('editName')" class="mt-1.5" />
                    </div>

                    <div>
                        <x-input-label for="editEmail" value="Correo electrónico *" />
                        <x-text-input id="editEmail" type="email" wire:model="editEmail" class="mt-1.5 block w-full" required />
                        <x-input-error :messages="$errors->get('editEmail')" class="mt-1.5" />
                    </div>

                    <div>
                        <x-input-label for="editRole" value="Rol operativo *" />
                        <select id="editRole" wire:model="editRole" class="mt-1.5 block w-full h-11 rounded-lg border-line text-sm text-ink focus:border-brand-turquesa focus:ring-brand-turquesa">
                            @foreach ($this->roles as $roleOption)
                                <option value="{{ $roleOption->value }}">{{ $roleOption->label() }}</option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('editRole')" class="mt-1.5" />
                    </div>

                    <div class="flex items-center justify-end gap-2.5 pt-4 border-t border-line">
                        <x-secondary-button type="button" wire:click="closeEditModal">Cancelar</x-secondary-button>
                        <x-primary-button type="submit" wire:loading.attr="disabled" wire:target="updateUser">
                            <x-icon name="check" class="w-4 h-4" />
                            Guardar cambios
                        </x-primary-button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- Modal: Restablecer contraseña --}}
    @if ($showResetPasswordModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-brand-noche/50 p-4" role="dialog" aria-modal="true" aria-labelledby="modal-reset-password-title">
            <div class="w-full max-w-lg rounded-2xl border border-line bg-white shadow-xl overflow-hidden">
                <div class="flex items-center justify-between border-b border-line px-6 py-4">
                    <div class="flex items-center gap-2.5">
                        <span class="inline-flex h-9 w-9 items-center justify-center rounded-xl bg-brand-50 text-brand-petroleo">
                            <x-icon name="key" class="w-5 h-5" />
                        </span>
                        <div>
                            <h2 id="modal-reset-password-title" class="text-base font-bold text-ink">Restablecer contraseña</h2>
                            <p class="text-xs text-ink-muted">Cuenta: {{ $resetPasswordUserName }}</p>
                        </div>
                    </div>
                    <button type="button" wire:click="closeResetPasswordModal" aria-label="Cerrar" class="rounded-lg p-1.5 text-ink-muted hover:bg-canvas">
                        <x-icon name="x-mark" class="w-5 h-5" />
                    </button>
                </div>

                <form wire:submit="resetUserPassword" class="p-6 space-y-4">
                    <div>
                        <div class="flex items-center justify-between gap-2">
                            <x-input-label for="newPassword" value="Nueva contraseña temporal *" />
                            <button
                                type="button"
                                wire:click="generateTemporaryPassword('reset')"
                                class="text-xs font-semibold text-brand-turquesa hover:text-brand-petroleo focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-turquesa rounded"
                            >
                                Generar clave temporal
                            </button>
                        </div>
                        <x-password-input id="newPassword" wire:model="newPassword" required autocomplete="new-password" />
                        <x-input-error :messages="$errors->get('newPassword')" class="mt-1.5" />
                    </div>

                    <div>
                        <x-input-label for="newPasswordConfirmation" value="Confirmar nueva contraseña *" />
                        <x-password-input id="newPasswordConfirmation" wire:model="newPasswordConfirmation" required autocomplete="new-password" />
                        <x-input-error :messages="$errors->get('newPasswordConfirmation')" class="mt-1.5" />
                    </div>

                    @if ($generatedTemporaryPassword)
                        <div class="rounded-xl border border-brand-turquesa/30 bg-brand-50 px-3.5 py-2.5 flex items-center justify-between gap-2 text-xs text-brand-petroleo">
                            <span class="truncate">
                                Clave temporal generada: <code class="font-mono font-bold select-all">{{ $generatedTemporaryPassword }}</code>
                            </span>
                            <button
                                type="button"
                                data-copy-text="{{ $generatedTemporaryPassword }}"
                                data-copy-feedback="Copiada"
                                class="shrink-0 rounded-lg border border-brand-turquesa/30 bg-white px-2.5 py-1 font-semibold text-brand-petroleo hover:bg-canvas"
                            >
                                Copiar
                            </button>
                        </div>
                    @endif

                    <label class="flex items-center gap-2.5 text-sm text-ink">
                        <input type="checkbox" wire:model="forcePasswordChange" class="rounded border-line text-brand-petroleo focus:ring-brand-turquesa">
                        <span>Exigir cambio de contraseña en el próximo ingreso</span>
                    </label>

                    <div class="flex items-center justify-end gap-2.5 pt-4 border-t border-line">
                        <x-secondary-button type="button" wire:click="closeResetPasswordModal">Cancelar</x-secondary-button>
                        <x-primary-button type="submit" wire:loading.attr="disabled" wire:target="resetUserPassword">
                            <x-icon name="check" class="w-4 h-4" />
                            Restablecer clave
                        </x-primary-button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- Modal: Confirmar desactivación / reactivación / reinicio de 2FA --}}
    @if ($confirmAction !== null)
        @php
            $confirmMeta = match ($confirmAction) {
                'deactivate' => [
                    'title' => 'Desactivar cuenta del CAPS',
                    'body' => "La cuenta de «{$confirmUserName}» quedará desactivada y sus sesiones activas se cerrarán de inmediato. Sus registros clínicos y de auditoría se conservan intactos.",
                    'button' => 'Desactivar cuenta',
                    'danger' => true,
                ],
                'reactivate' => [
                    'title' => 'Reactivar cuenta',
                    'body' => "La cuenta de «{$confirmUserName}» volverá a habilitarse para operar en el nodo local.",
                    'button' => 'Reactivar cuenta',
                    'danger' => false,
                ],
                default => [
                    'title' => 'Reiniciar verificación en dos pasos (2FA)',
                    'body' => "Se eliminará el dispositivo autenticador actual de «{$confirmUserName}» y se cerrarán sus sesiones activas. En su próximo ingreso deberá escanear un nuevo código QR.",
                    'button' => 'Reiniciar 2FA',
                    'danger' => true,
                ],
            };
        @endphp
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-brand-noche/50 p-4" role="dialog" aria-modal="true" aria-labelledby="modal-confirm-action-title">
            <div class="w-full max-w-md rounded-2xl border border-line bg-white shadow-xl overflow-hidden">
                <div class="p-6 space-y-3">
                    <h2 id="modal-confirm-action-title" class="text-lg font-bold text-ink">{{ $confirmMeta['title'] }}</h2>
                    <p class="text-sm text-ink-muted">{{ $confirmMeta['body'] }}</p>
                </div>
                <div class="flex items-center justify-end gap-2.5 border-t border-line bg-canvas px-6 py-4">
                    <x-secondary-button type="button" wire:click="cancelConfirmAction">Cancelar</x-secondary-button>
                    @if ($confirmMeta['danger'])
                        <x-danger-button type="button" wire:click="executeConfirmAction">
                            {{ $confirmMeta['button'] }}
                        </x-danger-button>
                    @else
                        <x-primary-button type="button" wire:click="executeConfirmAction">
                            {{ $confirmMeta['button'] }}
                        </x-primary-button>
                    @endif
                </div>
            </div>
        </div>
    @endif
</div>
