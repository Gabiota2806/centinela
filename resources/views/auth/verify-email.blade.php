<x-guest-layout title="Verificar correo">
    <div class="mb-6">
        <h2 class="text-2xl font-bold text-ink">Verificá tu correo electrónico</h2>
        <p class="mt-1.5 text-sm text-ink-muted">
            Antes de comenzar, confirmá tu dirección haciendo clic en el enlace que te enviamos por correo. Si no lo recibiste, podés solicitar uno nuevo.
        </p>
    </div>

    @if (session('status') == 'verification-link-sent')
        <div class="mb-4 rounded-xl border border-ok/30 bg-ok/10 px-4 py-3 text-sm font-medium text-ok">
            Se envió un nuevo enlace de verificación al correo electrónico registrado en tu cuenta.
        </div>
    @endif

    <div class="mt-6 flex flex-col sm:flex-row items-center justify-between gap-3">
        <form method="POST" action="{{ route('verification.send') }}" class="w-full sm:w-auto">
            @csrf

            <x-primary-button class="w-full sm:w-auto">
                Reenviar enlace de verificación
            </x-primary-button>
        </form>

        <form method="POST" action="{{ route('logout') }}">
            @csrf

            <button type="submit" class="text-sm font-semibold text-ink-muted hover:text-ink underline rounded-md focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-turquesa">
                Cerrar sesión
            </button>
        </form>
    </div>
</x-guest-layout>
