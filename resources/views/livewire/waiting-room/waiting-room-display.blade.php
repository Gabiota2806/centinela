@php
    $accentBorder = static fn (\App\Enums\TriagePriority $priority): string => match ($priority) {
        \App\Enums\TriagePriority::RED => 'border-s-red-600',
        \App\Enums\TriagePriority::ORANGE => 'border-s-orange-600',
        \App\Enums\TriagePriority::YELLOW => 'border-s-yellow-500',
        \App\Enums\TriagePriority::GREEN => 'border-s-green-600',
        \App\Enums\TriagePriority::BLUE => 'border-s-blue-600',
    };
@endphp

<div
    class="min-h-screen flex flex-col bg-canvas"
    wire:poll.30s="refreshDisplay"
    data-testid="waiting-room-display"
    data-centinela-ws-channel="caps.waiting-room"
    data-centinela-ws-visibility="public"
    data-centinela-ws-event=".clinical-queue.updated"
    data-centinela-ws-livewire-event="realtime-waiting-room"
    data-centinela-ws-chime-on-call="true"
>
    {{-- Barra superior optimizada para televisor/monitor de sala de espera --}}
    <header class="bg-brand-noche text-white border-b border-white/10">
        <div class="max-w-7xl mx-auto px-5 sm:px-8 py-4 flex flex-wrap items-center justify-between gap-4">
            <div class="flex items-center gap-4 min-w-0">
                <div class="w-12 h-12 rounded-xl bg-white/10 grid place-items-center shrink-0">
                    <x-application-logo negative class="w-9 h-9" />
                </div>
                <div class="min-w-0">
                    <p class="text-xs font-semibold uppercase tracking-widest text-brand-50/80">
                        Centinela · Sala de Espera
                    </p>
                    <h1 class="text-xl sm:text-2xl font-extrabold tracking-tight truncate">
                        {{ config('centinela.node_name') }}
                    </h1>
                </div>
            </div>

            <div class="flex items-center gap-3 sm:gap-4">
                <button
                    type="button"
                    wire:ignore
                    data-waiting-room-sound-toggle
                    aria-pressed="false"
                    class="inline-flex items-center gap-2 rounded-xl border border-white/20 bg-white/10 px-3.5 py-2 text-xs sm:text-sm font-semibold text-white hover:bg-white/20 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-50 transition"
                >
                    <span data-sound-icon-off class="inline-flex">
                        <x-icon name="speaker-x-mark" class="w-4 h-4" />
                    </span>
                    <span data-sound-icon-on class="hidden">
                        <x-icon name="speaker-wave" class="w-4 h-4 text-brand-50" />
                    </span>
                    <span data-sound-label>Activar aviso sonoro</span>
                </button>

                <div class="rounded-xl bg-white/10 border border-white/15 px-4 py-2 text-right">
                    <p class="text-[11px] uppercase tracking-wider text-white/70">Hora local</p>
                    <p class="font-mono text-2xl sm:text-3xl font-extrabold leading-none tracking-tight" data-waiting-room-clock>
                        {{ $currentTime }}
                    </p>
                </div>
            </div>
        </div>
    </header>

    {{-- Contenido principal en 2 columnas: Llamados + Próximos en espera --}}
    <main class="flex-1 max-w-7xl w-full mx-auto px-5 sm:px-8 py-6 sm:py-8">
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 lg:gap-8 items-start">
            {{-- Columna izquierda: Turnos llamados a consultorio --}}
            <section aria-labelledby="called-section-title" class="lg:col-span-5 space-y-4">
                <div class="flex items-center justify-between gap-2">
                    <div class="flex items-center gap-2.5">
                        <span class="inline-flex h-9 w-9 items-center justify-center rounded-xl bg-brand-petroleo text-white">
                            <x-icon name="megaphone" class="w-5 h-5" />
                        </span>
                        <h2 id="called-section-title" class="text-lg sm:text-xl font-extrabold text-ink">
                            Llamados a consultorio
                        </h2>
                    </div>
                    <span class="inline-flex items-center rounded-full bg-brand-50 px-3 py-1 text-xs font-bold text-brand-petroleo">
                        {{ $this->calledItems->count() }}
                    </span>
                </div>

                @if ($this->calledItems->isEmpty())
                    <div class="rounded-2xl border-2 border-dashed border-line bg-white/80 p-8 sm:p-10 text-center space-y-2">
                        <x-icon name="clock" class="w-10 h-10 text-ink-subtle mx-auto" />
                        <p class="text-base sm:text-lg font-bold text-ink">Aguardando próximo llamado</p>
                        <p class="text-sm text-ink-muted">
                            Cuando tu número de ticket aparezca aquí, acercate al consultorio.
                        </p>
                    </div>
                @else
                    <div class="space-y-4" data-testid="waiting-room-called-list">
                        @foreach ($this->calledItems as $item)
                            <article
                                wire:key="called-ticket-{{ $item['id'] }}"
                                class="rounded-2xl border border-brand-turquesa/40 border-s-8 {{ $accentBorder($item['priority']) }} bg-white p-5 sm:p-6 shadow-card ring-2 ring-brand-turquesa/20"
                            >
                                <div class="flex items-start justify-between gap-3">
                                    <div>
                                        <p class="text-xs font-bold uppercase tracking-widest text-brand-turquesa">
                                            Pasar a consultorio
                                        </p>
                                        <p class="mt-1 font-mono text-4xl sm:text-5xl font-black tracking-tight text-brand-noche">
                                            {{ $item['ticket'] }}
                                        </p>
                                    </div>
                                    <span class="inline-flex items-center rounded-full px-3 py-1 text-xs font-bold {{ $item['priority']->badgeClasses() }}">
                                        {{ $item['priority']->label() }}
                                    </span>
                                </div>
                                <div class="mt-4 pt-3 border-t border-line flex items-center justify-between text-xs sm:text-sm text-ink-muted">
                                    <span class="inline-flex items-center gap-1.5 font-semibold text-brand-petroleo">
                                        <x-icon name="arrow-right" class="w-4 h-4" />
                                        Presentar ticket en puerta
                                    </span>
                                    <span class="font-mono font-semibold text-ink">Llamado {{ $item['called_at'] }}</span>
                                </div>
                            </article>
                        @endforeach
                    </div>
                @endif
            </section>

            {{-- Columna derecha: Orden de atención y espera estimada --}}
            <section aria-labelledby="queue-section-title" class="lg:col-span-7 space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="flex items-center gap-2.5">
                        <span class="inline-flex h-9 w-9 items-center justify-center rounded-xl bg-brand-50 text-brand-petroleo">
                            <x-icon name="clipboard-list" class="w-5 h-5" />
                        </span>
                        <h2 id="queue-section-title" class="text-lg sm:text-xl font-extrabold text-ink">
                            Próximos turnos en espera
                        </h2>
                    </div>

                    <div class="flex items-center gap-2 text-xs font-semibold">
                        <span class="inline-flex items-center gap-1.5 rounded-full border border-line bg-white px-3 py-1 text-ink">
                            En espera: <strong>{{ $this->waitingItems->count() }}</strong>
                        </span>
                        @if ($this->inConsultationCount > 0)
                            <span class="inline-flex items-center gap-1.5 rounded-full border border-line bg-white px-3 py-1 text-brand-petroleo">
                                En consultorio: <strong>{{ $this->inConsultationCount }}</strong>
                            </span>
                        @endif
                    </div>
                </div>

                @if ($this->waitingItems->isEmpty())
                    <div class="rounded-2xl border border-line bg-white p-10 text-center shadow-card space-y-2">
                        <x-icon name="check-circle" class="w-10 h-10 text-ok mx-auto" />
                        <p class="text-lg font-bold text-ink">No hay turnos pendientes en sala de espera</p>
                        <p class="text-sm text-ink-muted">
                            Los nuevos ingresos registrados en admisión aparecerán automáticamente en pantalla.
                        </p>
                    </div>
                @else
                    <div class="rounded-2xl border border-line bg-white shadow-card overflow-hidden" data-testid="waiting-room-queue-list">
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-line">
                                <thead class="bg-brand-50/60">
                                    <tr>
                                        <th scope="col" class="px-5 py-3.5 text-left text-xs font-bold uppercase tracking-wider text-brand-petroleo">
                                            Orden
                                        </th>
                                        <th scope="col" class="px-5 py-3.5 text-left text-xs font-bold uppercase tracking-wider text-brand-petroleo">
                                            N.º de Ticket
                                        </th>
                                        <th scope="col" class="px-5 py-3.5 text-left text-xs font-bold uppercase tracking-wider text-brand-petroleo">
                                            Prioridad
                                        </th>
                                        <th scope="col" class="px-5 py-3.5 text-right text-xs font-bold uppercase tracking-wider text-brand-petroleo">
                                            Espera estimada
                                        </th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-line bg-white">
                                    @foreach ($this->waitingItems as $item)
                                        <tr wire:key="waiting-ticket-{{ $item['id'] }}" @class(['bg-brand-50/25' => $item['position'] === 1])>
                                            <td class="px-5 py-4 whitespace-nowrap">
                                                <span class="inline-flex h-9 w-9 items-center justify-center rounded-xl font-extrabold text-sm {{ $item['position'] === 1 ? 'bg-brand-petroleo text-white' : 'bg-canvas text-ink border border-line' }}">
                                                    #{{ $item['position'] }}
                                                </span>
                                            </td>
                                            <td class="px-5 py-4 whitespace-nowrap">
                                                <span class="font-mono text-xl sm:text-2xl font-extrabold tracking-tight text-ink">
                                                    {{ $item['ticket'] }}
                                                </span>
                                            </td>
                                            <td class="px-5 py-4 whitespace-nowrap">
                                                <span class="inline-flex items-center rounded-full px-3 py-1 text-xs sm:text-sm font-bold {{ $item['priority']->badgeClasses() }}">
                                                    {{ $item['priority']->label() }}
                                                </span>
                                            </td>
                                            <td class="px-5 py-4 whitespace-nowrap text-right">
                                                <span class="inline-flex items-center gap-1.5 font-bold text-sm sm:text-base {{ $item['estimated_minutes'] <= 5 ? 'text-brand-petroleo' : 'text-ink' }}">
                                                    <x-icon name="clock" class="w-4 h-4 text-ink-muted" />
                                                    {{ $item['estimated_label'] }}
                                                </span>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endif
            </section>
        </div>
    </main>

    {{-- Pie informativo de privacidad y estimación --}}
    <footer class="border-t border-line bg-white/90">
        <div class="max-w-7xl mx-auto px-5 sm:px-8 py-3 flex flex-wrap items-center justify-between gap-2 text-xs text-ink-muted">
            <p class="inline-flex items-center gap-2">
                <x-icon name="lock-closed" class="w-4 h-4 text-brand-petroleo shrink-0" />
                Por privacidad (Ley N.º 25.326), esta pantalla muestra únicamente el número de ticket.
            </p>
            <p>
                Los tiempos son estimativos y pueden variar ante urgencias clínicas (Sistema Manchester).
            </p>
        </div>
    </footer>
</div>
