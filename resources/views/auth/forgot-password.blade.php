<x-guest-layout title="Recuperar contraseña">
    <div class="mb-6">
        <h2 class="text-2xl font-bold text-ink">Recuperá tu contraseña</h2>
        <p class="mt-1.5 text-sm text-ink-muted">
            Ingresá tu correo electrónico y te enviaremos un enlace para definir una nueva contraseña.
        </p>
    </div>

    <div class="mb-5 rounded-xl border border-brand-turquesa/30 bg-brand-50 px-4 py-3 text-xs text-brand-petroleo flex items-start gap-2.5">
        <x-icon name="shield-check" class="w-4 h-4 shrink-0 mt-0.5" />
        <p>
            Al iniciar sesión con tu nueva contraseña seguirá siendo necesaria tu <strong>verificación en dos pasos (2FA)</strong>. Si perdiste acceso al autenticador, solicitá el reinicio al Administrador del CAPS.
        </p>
    </div>

    <x-auth-session-status class="mb-4" :status="session('status')" />

    <form method="POST" action="{{ route('password.email') }}">
        @csrf

        <div>
            <x-input-label for="email" value="Correo electrónico" />
            <x-text-input id="email" class="block mt-1.5 w-full" type="email" name="email" :value="old('email')" required autofocus autocomplete="username" />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <x-primary-button class="w-full mt-6 h-12 text-base">
            Enviar enlace de recuperación
        </x-primary-button>

        <div class="mt-4 text-center">
            <a href="{{ route('login') }}" class="text-sm font-semibold text-brand-turquesa hover:text-brand-petroleo focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-turquesa rounded-md">
                Volver a ingresar
            </a>
        </div>
    </form>
</x-guest-layout>
