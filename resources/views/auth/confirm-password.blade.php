<x-guest-layout title="Confirmar contraseña">
    <div class="mb-6">
        <h2 class="text-2xl font-bold text-ink">Confirmá tu contraseña</h2>
        <p class="mt-1.5 text-sm text-ink-muted">
            Esta es un área protegida del sistema. Confirmá tu contraseña antes de continuar.
        </p>
    </div>

    <form method="POST" action="{{ route('password.confirm') }}">
        @csrf

        <div>
            <x-input-label for="password" value="Contraseña" />
            <x-password-input id="password" name="password" required autocomplete="current-password" />
            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <x-primary-button class="w-full mt-6 h-12 text-base">
            Confirmar
        </x-primary-button>
    </form>
</x-guest-layout>
