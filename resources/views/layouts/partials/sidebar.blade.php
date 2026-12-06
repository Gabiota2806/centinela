@php
    $items = collect(config('centinela.navigation', []))
        ->filter(fn (array $item) => Route::has($item['route'])
            && (! isset($item['can']) || Gate::allows($item['can'])));
@endphp

{{-- Fondo del menú deslizable (tablet/celular) --}}
<div x-show="sidebarOpen"
     x-cloak
     x-transition.opacity
     x-on:click="sidebarOpen = false"
     class="lg:hidden fixed inset-0 z-40 bg-brand-noche/50"></div>

{{-- Carril reservado en escritorio: evita reflow de tablas y del mapa Leaflet en modo inteligente --}}
<div class="lg:shrink-0 lg:transition-[width] lg:duration-200"
     :class="sidebarMode === 'expanded' ? 'lg:w-64' : 'lg:w-[4.5rem]'">
    <aside data-testid="sidebar"
           :data-sidebar-mode="sidebarMode"
           x-on:mouseenter="if (sidebarMode === 'smart') sidebarHovered = true"
           x-on:mouseleave="if (sidebarMode === 'smart') sidebarHovered = false"
           x-on:focusin="if (sidebarMode === 'smart') sidebarHovered = true"
           x-on:focusout="if (sidebarMode === 'smart' && ! $el.contains($event.relatedTarget)) sidebarHovered = false"
           class="fixed inset-y-0 start-0 z-50 w-64 -translate-x-full bg-white border-e border-line flex flex-col p-3 transition-[transform,width,box-shadow] duration-200
                  lg:fixed lg:top-16 lg:bottom-0 lg:start-0 lg:z-20 lg:translate-x-0"
           :class="{
               'translate-x-0': sidebarOpen,
               'lg:w-64': ! collapsed,
               'lg:w-[4.5rem]': collapsed,
               'lg:shadow-modal': smartOverlayActive,
           }"
           aria-label="Navegación principal">

        <div class="lg:hidden flex items-center justify-between px-2 pb-3 mb-2 border-b border-line">
            <x-centinela-logo :tagline="false" />
            <button type="button"
                    class="p-2 rounded-lg text-ink-muted hover:bg-canvas focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-turquesa"
                    x-on:click="sidebarOpen = false"
                    aria-label="Cerrar menú">
                <x-icon name="x-mark" />
            </button>
        </div>

        {{-- Control flotante en el borde derecho: ciclo Expandido → Colapsado → Inteligente --}}
        <button type="button"
                data-testid="sidebar-collapse"
                class="hidden lg:inline-flex items-center justify-center absolute top-5 -end-3.5 z-30 w-7 h-7 rounded-full border shadow-card transition-colors duration-150 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-turquesa"
                :class="sidebarMode === 'smart'
                    ? 'bg-brand-50 text-brand-petroleo border-brand-turquesa/50 hover:bg-brand-petroleo hover:text-white'
                    : 'bg-white text-ink-muted border-line hover:bg-brand-50 hover:text-brand-petroleo hover:border-brand-turquesa/40'"
                x-on:click="cycleSidebarMode()"
                :title="sidebarModeTooltip()"
                :aria-label="sidebarModeTooltip()"
                :aria-expanded="(! collapsed).toString()">
            <span x-show="sidebarMode !== 'smart'" class="inline-flex">
                <x-icon name="chevron-left" class="w-4 h-4 transition-transform duration-200" ::class="sidebarMode === 'collapsed' && 'rotate-180'" />
            </span>
            <span x-show="sidebarMode === 'smart'" x-cloak class="inline-flex">
                <x-icon name="sparkles" class="w-4 h-4" />
            </span>
        </button>

        <nav class="flex flex-col gap-1 overflow-y-auto">
            @foreach ($items as $item)
                <x-sidebar-link :href="route($item['route'])"
                                :active="request()->routeIs($item['route'])"
                                :icon="$item['icon']"
                                :label="$item['label']" />
            @endforeach
        </nav>
    </aside>
</div>
