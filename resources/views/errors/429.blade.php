@php
    $resolvedRetryAfter = isset($retryAfter)
        ? max(1, (int) $retryAfter)
        : (isset($exception) && method_exists($exception, 'getHeaders') && is_numeric($exception->getHeaders()['Retry-After'] ?? null)
            ? max(1, (int) $exception->getHeaders()['Retry-After'])
            : 60);

    $resolvedChannelId = (string) ($channelId ?? '');
    $resolvedRedirectUrl = (string) ($redirectUrl ?? route('login'));
    $resolvedWsEnabled = (bool) ($wsEnabled ?? false);
    $resolvedReverb = is_array($reverbClient ?? null) ? $reverbClient : config('centinela.reverb_client', []);
@endphp

<x-guest-layout title="Demasiados intentos">
    <div
        data-rate-limit-panel
        data-channel-id="{{ $resolvedChannelId }}"
        data-retry-after="{{ $resolvedRetryAfter }}"
        data-redirect-url="{{ $resolvedRedirectUrl }}"
        data-ws-enabled="{{ $resolvedWsEnabled ? 'true' : 'false' }}"
        data-reverb-key="{{ $resolvedReverb['key'] ?? '' }}"
        data-reverb-host="{{ $resolvedReverb['host'] ?? 'localhost' }}"
        data-reverb-port="{{ $resolvedReverb['port'] ?? 8080 }}"
        data-reverb-scheme="{{ $resolvedReverb['scheme'] ?? 'http' }}"
        class="text-center"
    >
        <div class="mx-auto mb-4 inline-flex h-12 w-12 items-center justify-center rounded-2xl bg-warn/10 text-warn">
            <x-icon name="clock" class="w-6 h-6" />
        </div>

        <p class="text-xs font-bold tracking-wider uppercase text-warn">Error 429</p>
        <h2 data-rate-limit-title class="mt-1 text-2xl font-bold text-ink">Demasiados intentos</h2>

        <p data-rate-limit-message class="mt-3 text-sm text-ink-muted leading-relaxed">
            Superaste el límite de intentos permitidos. Por seguridad, esperá
            <span class="font-semibold text-ink"><span data-rate-limit-seconds>{{ $resolvedRetryAfter }}</span> segundos</span>
            antes de volver a intentarlo.
        </p>

        <a
            href="{{ $resolvedRedirectUrl }}"
            data-rate-limit-action
            aria-disabled="true"
            class="mt-6 w-full inline-flex items-center justify-center gap-2 h-11 px-4 rounded-xl bg-brand-petroleo text-white text-sm font-semibold shadow-sm hover:bg-brand-noche focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-turquesa transition opacity-60 pointer-events-none"
        >
            Volver a ingresar
        </a>
    </div>
</x-guest-layout>
