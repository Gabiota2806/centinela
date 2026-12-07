<x-guest-layout title="Configurar verificación en dos pasos">
    <div class="mb-5">
        <span class="inline-flex items-center gap-1.5 rounded-full bg-brand-50 px-3 py-1 text-xs font-semibold text-brand-petroleo">
            <x-icon name="shield-check" class="w-4 h-4" />
            Seguridad obligatoria · 2FA
        </span>
        <h2 class="mt-3 text-2xl font-bold text-ink">Activá la verificación en dos pasos</h2>
        <p class="mt-1.5 text-sm text-ink-muted">
            Escaneá este código QR con tu aplicación autenticadora (Google Authenticator, Aegis o Authy) para vincular la cuenta <strong class="text-ink">{{ $userEmail }}</strong>.
        </p>
    </div>

    <div class="rounded-xl border border-line bg-canvas p-4 flex flex-col items-center">
        <div class="rounded-xl bg-white p-3 border border-line shadow-sm" data-testid="two-factor-qr">
            {!! $qrCodeSvg !!}
        </div>

        <div class="mt-3 w-full text-center">
            <p class="text-xs text-ink-muted">¿No podés escanear? Ingresá esta clave manual:</p>
            <div class="mt-1.5 flex items-center justify-center gap-2">
                <code class="rounded-lg border border-line bg-white px-2.5 py-1 text-xs font-mono font-semibold text-ink tracking-wider select-all">
                    {{ $formattedSecret }}
                </code>
                <button
                    type="button"
                    data-copy-text="{{ $secret }}"
                    data-copy-feedback="Copiada"
                    class="inline-flex items-center rounded-lg border border-line bg-white px-2.5 py-1 text-xs font-semibold text-brand-petroleo hover:bg-brand-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-turquesa"
                >
                    Copiar
                </button>
            </div>
        </div>
    </div>

    <form method="POST" action="{{ route('two-factor.setup.store') }}" class="mt-5">
        @csrf

        <div>
            <x-input-label for="code" value="Código de 6 dígitos de la aplicación" />
            <x-text-input
                id="code"
                name="code"
                type="text"
                inputmode="numeric"
                autocomplete="one-time-code"
                maxlength="6"
                placeholder="000000"
                class="block mt-1.5 w-full text-center font-mono text-xl tracking-[0.4em]"
                required
                autofocus
            />
            <x-input-error :messages="$errors->get('code')" class="mt-2" />
        </div>

        <x-primary-button class="w-full mt-5 h-12 text-base">
            Activar verificación en dos pasos
        </x-primary-button>
    </form>

    <form method="POST" action="{{ route('two-factor.cancel') }}" class="mt-4 text-center">
        @csrf
        <button type="submit" class="text-sm font-semibold text-ink-muted hover:text-ink focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-turquesa rounded-md">
            Cancelar y volver a ingresar
        </button>
    </form>
</x-guest-layout>
