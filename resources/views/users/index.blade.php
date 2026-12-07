<x-app-layout title="Gestión de Personal">
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-2xl font-extrabold tracking-tight text-ink">Gestión de Personal del CAPS</h1>
                <p class="mt-1 text-sm text-ink-muted">
                    Administrá cuentas, roles operativos, restablecimiento de contraseñas y verificación en dos pasos (2FA).
                </p>
            </div>
            <span class="inline-flex items-center gap-1.5 rounded-full border border-line bg-brand-50 px-3 py-1 text-xs font-semibold text-brand-petroleo">
                <x-icon name="shield-check" class="w-4 h-4 text-brand-turquesa" />
                Acceso exclusivo Administrador del Sistema
            </span>
        </div>
    </x-slot>

    <div class="p-4 sm:p-6 lg:p-8">
        <div class="max-w-7xl mx-auto">
            <livewire:admin.user-management />
        </div>
    </div>
</x-app-layout>
