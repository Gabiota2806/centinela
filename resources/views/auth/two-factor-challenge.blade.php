@php
    $useRecovery = old('use_recovery') === '1' || $errors->has('recovery_code');
@endphp

<x-guest-layout title="Verificación en dos pasos">
    <div class="mb-6">
        <span class="inline-flex items-center gap-1.5 rounded-full bg-brand-50 px-3 py-1 text-xs font-semibold text-brand-petroleo">
            <x-icon name="shield-check" class="w-4 h-4" />
            Verificación en dos pasos
        </span>
        <h2 class="mt-3 text-2xl font-bold text-ink">Confirmá tu identidad</h2>
        <p class="mt-1.5 text-sm text-ink-muted">
            Ingresá el código de seguridad para completar el acceso con <strong class="text-ink">{{ $userEmail }}</strong>.
        </p>
    </div>

    <form method="POST" action="{{ route('two-factor.challenge.store') }}" data-two-factor-form>
        @csrf

        <div data-two-factor-totp-panel @class(['hidden' => $useRecovery])>
            <x-input-label for="code" value="Código de 6 dígitos del autenticador" />
            <x-text-input
                id="code"
                name="code"
                type="text"
                inputmode="numeric"
                autocomplete="one-time-code"
                maxlength="6"
                placeholder="000000"
                class="block mt-1.5 w-full text-center font-mono text-xl tracking-[0.4em]"
                :disabled="$useRecovery"
                :autofocus="! $useRecovery"
            />
            <x-input-error :messages="$errors->get('code')" class="mt-2" />
        </div>

        <div data-two-factor-recovery-panel @class(['hidden' => ! $useRecovery])>
            <x-input-label for="recovery_code" value="Código de recuperación de un solo uso" />
            <x-text-input
                id="recovery_code"
                name="recovery_code"
                type="text"
                autocomplete="one-time-code"
                placeholder="XXXX-XXXX"
                class="block mt-1.5 w-full text-center font-mono text-lg tracking-widest uppercase"
                :disabled="! $useRecovery"
                :autofocus="$useRecovery"
            />
            <x-input-error :messages="$errors->get('recovery_code')" class="mt-2" />
        </div>

        <x-primary-button class="w-full mt-6 h-12 text-base">
            Verificar e ingresar
        </x-primary-button>

        <div class="mt-4 text-center">
            <button
                type="button"
                data-two-factor-toggle
                class="text-sm font-semibold text-brand-turquesa hover:text-brand-petroleo focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-turquesa rounded-md"
            >
                {{ $useRecovery ? 'Usar código de 6 dígitos del autenticador' : 'Usar un código de recuperación' }}
            </button>
        </div>
    </form>

    <form method="POST" action="{{ route('two-factor.cancel') }}" class="mt-3 text-center">
        @csrf
        <button type="submit" class="text-sm font-medium text-ink-muted hover:text-ink focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-turquesa rounded-md">
            Cancelar y volver a ingresar
        </button>
    </form>
</x-guest-layout>
