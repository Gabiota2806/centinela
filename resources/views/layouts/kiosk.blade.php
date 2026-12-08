@php
    $reverbClient = config('centinela.reverb_client', []);
    $reverbEnabled = config('broadcasting.default') === 'reverb' && filled($reverbClient['key'] ?? '');
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        @include('layouts.partials.head-meta', ['title' => $title ?? 'Sala de Espera'])

        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @livewireStyles
    </head>
    <body
        class="font-sans text-ink antialiased bg-canvas min-h-screen flex flex-col"
        data-reverb-enabled="{{ $reverbEnabled ? 'true' : 'false' }}"
        data-reverb-key="{{ $reverbClient['key'] ?? '' }}"
        data-reverb-host="{{ $reverbClient['host'] ?? 'localhost' }}"
        data-reverb-port="{{ $reverbClient['port'] ?? 8080 }}"
        data-reverb-scheme="{{ $reverbClient['scheme'] ?? 'http' }}"
    >
        {{ $slot }}

        @livewireScripts
    </body>
</html>
