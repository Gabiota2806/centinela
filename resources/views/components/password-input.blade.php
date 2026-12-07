@props(['disabled' => false])

<div data-password-field class="relative mt-1.5">
    <input
        @disabled($disabled)
        type="password"
        data-password-input
        {{ $attributes->merge(['class' => 'block w-full h-11 pe-11 border-line text-ink placeholder:text-ink-subtle focus:border-brand-turquesa focus:ring-brand-turquesa rounded-lg shadow-sm']) }}
    >

    <button
        type="button"
        data-password-toggle
        aria-label="Mostrar contraseña"
        aria-pressed="false"
        title="Mostrar contraseña"
        class="absolute inset-y-0 end-0 flex items-center justify-center w-11 text-ink-muted hover:text-brand-petroleo focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-turquesa rounded-e-lg transition-colors"
    >
        <span data-password-icon-show class="inline-flex">
            <x-icon name="eye" class="w-5 h-5" />
        </span>
        <span data-password-icon-hide class="hidden">
            <x-icon name="eye-slash" class="w-5 h-5" />
        </span>
    </button>
</div>
