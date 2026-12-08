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

        @include('layouts.partials.head-meta', ['title' => $title ?? null])

        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @livewireStyles
    </head>
    <body
        class="font-sans text-ink antialiased bg-canvas"
        data-reverb-enabled="{{ $reverbEnabled ? 'true' : 'false' }}"
        data-reverb-key="{{ $reverbClient['key'] ?? '' }}"
        data-reverb-host="{{ $reverbClient['host'] ?? 'localhost' }}"
        data-reverb-port="{{ $reverbClient['port'] ?? 8080 }}"
        data-reverb-scheme="{{ $reverbClient['scheme'] ?? 'http' }}"
    >
        {{-- Estado de la barra lateral: `sidebarMode` (expanded | collapsed | smart, persistido) y `sidebarOpen` (tablet/celular). --}}
        <div
            x-data="{
                sidebarOpen: false,
                sidebarMode: (() => {
                    const saved = localStorage.getItem('centinela.sidebar.mode');
                    if (['expanded', 'collapsed', 'smart'].includes(saved)) {
                        return saved;
                    }
                    return localStorage.getItem('centinela.sidebar.collapsed') === '1' ? 'collapsed' : 'expanded';
                })(),
                sidebarHovered: false,
                get collapsed() {
                    return this.sidebarMode === 'collapsed' || (this.sidebarMode === 'smart' && ! this.sidebarHovered);
                },
                get smartOverlayActive() {
                    return this.sidebarMode === 'smart' && this.sidebarHovered;
                },
                cycleSidebarMode() {
                    const order = ['expanded', 'collapsed', 'smart'];
                    this.sidebarMode = order[(order.indexOf(this.sidebarMode) + 1) % order.length];
                    this.sidebarHovered = false;
                    localStorage.setItem('centinela.sidebar.mode', this.sidebarMode);
                    localStorage.setItem('centinela.sidebar.collapsed', this.sidebarMode === 'expanded' ? '0' : '1');
                },
                sidebarModeTooltip() {
                    if (this.sidebarMode === 'expanded') {
                        return 'Colapsar menú';
                    }
                    if (this.sidebarMode === 'collapsed') {
                        return 'Activar modo inteligente (auto-despliegue al pasar el cursor)';
                    }
                    return 'Modo inteligente activo · Clic para fijar menú expandido';
                },
            }"
            x-on:keydown.escape.window="sidebarOpen = false"
            class="min-h-screen flex flex-col"
        >
            @include('layouts.partials.topbar')

            <div class="flex flex-1">
                @include('layouts.partials.sidebar')

                <div class="flex-1 min-w-0">
                    @isset($header)
                        <header class="bg-white border-b border-line">
                            <div class="px-4 py-5 sm:px-6 lg:px-8">
                                {{ $header }}
                            </div>
                        </header>
                    @endisset

                    <main>
                        {{ $slot }}
                    </main>
                </div>
            </div>
        </div>

        @livewireScripts
    </body>
</html>
