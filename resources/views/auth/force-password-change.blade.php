<x-guest-layout title="Cambiar contraseña">
    <div class="mb-6">
        <span class="inline-flex items-center gap-1.5 rounded-full bg-warn/10 px-3 py-1 text-xs font-semibold text-warn">
            <x-icon name="lock-closed" class="w-4 h-4" />
            Cambio obligatorio de clave
        </span>
        <h2 class="mt-3 text-2xl font-bold text-ink">Definí tu nueva contraseña</h2>
        <p class="mt-1.5 text-sm text-ink-muted">
            Tu cuenta tiene una contraseña temporal asignada por el Administrador. Elegí una contraseña personal para continuar operando en Centinela.
        </p>
    </div>

    <form method="POST" action="{{ route('password.force.update') }}">
        @csrf
        @method('PUT')

        <div>
            <x-input-label for="current_password" value="Contraseña temporal actual" />
            <x-password-input id="current_password" name="current_password" required autofocus autocomplete="current-password" />
            <x-input-error :messages="$errors->get('current_password')" class="mt-2" />
        </div>

        <div class="mt-4">
            <x-input-label for="password" value="Nueva contraseña" />
            <x-password-input id="password" name="password" required autocomplete="new-password" />
            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <div class="mt-4">
            <x-input-label for="password_confirmation" value="Confirmar nueva contraseña" />
            <x-password-input id="password_confirmation" name="password_confirmation" required autocomplete="new-password" />
            <x-input-error :messages="$errors->get('password_confirmation')" class="mt-2" />
        </div>

        <x-primary-button class="w-full mt-6 h-12 text-base">
            Guardar nueva contraseña
        </x-primary-button>
    </form>

    <form method="POST" action="{{ route('logout') }}" class="mt-4 text-center">
        @csrf
        <button type="submit" class="text-sm font-medium text-ink-muted hover:text-ink focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-turquesa rounded-md">
            Cerrar sesión
        </button>
    </form>
</x-guest-layout>
