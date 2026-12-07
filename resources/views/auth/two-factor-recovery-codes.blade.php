<x-guest-layout title="Códigos de recuperación">
    <div class="mb-5">
        <span class="inline-flex items-center gap-1.5 rounded-full bg-ok/10 px-3 py-1 text-xs font-semibold text-ok">
            <x-icon name="check-circle" class="w-4 h-4" />
            2FA activado correctamente
        </span>
        <h2 class="mt-3 text-2xl font-bold text-ink">Guardá tus códigos de recuperación</h2>
        <p class="mt-1.5 text-sm text-ink-muted">
            Cada código sirve para un único ingreso en caso de pérdida del dispositivo autenticador. Se muestran por única vez.
        </p>
    </div>

    <div class="rounded-xl border border-warn/40 bg-warn/10 px-4 py-3 text-xs text-warn flex items-start gap-2.5 mb-4">
        <x-icon name="exclamation-triangle" class="w-4 h-4 shrink-0 mt-0.5" />
        <p>
            Anotalos o copialos en un lugar seguro. Si perdés tanto tu autenticador como estos códigos, deberás pedir al Administrador del CAPS que reinicie tu 2FA.
        </p>
    </div>

    <div class="rounded-xl border border-line bg-canvas p-4">
        <div class="grid grid-cols-2 gap-2.5" data-testid="recovery-codes-list">
            @foreach ($recoveryCodes as $recoveryCode)
                <code class="rounded-lg border border-line bg-white px-3 py-2 text-center font-mono text-sm font-bold text-ink tracking-wider select-all">
                    {{ $recoveryCode }}
                </code>
            @endforeach
        </div>

        <div class="mt-3 flex justify-end">
            <button
                type="button"
                data-copy-text="{{ implode("\n", $recoveryCodes) }}"
                data-copy-feedback="Códigos copiados"
                class="inline-flex items-center gap-1.5 rounded-lg border border-line bg-white px-3 py-1.5 text-xs font-semibold text-brand-petroleo hover:bg-brand-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-turquesa"
            >
                Copiar todos los códigos
            </button>
        </div>
    </div>

    <form method="POST" action="{{ route('two-factor.recovery-codes.acknowledge') }}" class="mt-5">
        @csrf
        <x-primary-button class="w-full h-12 text-base">
            Ya guardé los códigos, continuar
        </x-primary-button>
    </form>
</x-guest-layout>
