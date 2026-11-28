@php
    $num = fn (?float $v, int $d = 1) => $v === null ? '—' : number_format($v, $d, ',', '.');
@endphp

<div>
    @if ($show)
        <div class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-brand-noche/60 p-4 sm:items-center"
             role="dialog" aria-modal="true" aria-labelledby="neighborhood-detail-title"
             x-data x-init="$nextTick(() => $refs.close?.focus())"
             x-on:keydown.escape.window="$wire.close()"
             x-on:click.self="$wire.close()">
            <div class="my-8 w-full max-w-2xl rounded-2xl border border-line bg-white shadow-modal sm:my-0">
                <header class="flex items-start justify-between gap-3 border-b border-line p-5">
                    <div class="flex items-start gap-3">
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-brand-petroleo">
                            <x-icon name="map-pin" class="w-5 h-5" />
                        </span>
                        <div>
                            <h2 id="neighborhood-detail-title" class="text-lg font-extrabold leading-tight text-ink">
                                {{ $detail?->name ?? 'Detalle del barrio' }}
                            </h2>
                            <p class="mt-0.5 text-xs text-ink-muted">Formosa Capital · datos agregados sin información personal</p>
                        </div>
                    </div>
                    <button type="button" x-ref="close" wire:click="close" aria-label="Cerrar"
                            class="rounded-lg p-1 text-ink-muted hover:bg-canvas hover:text-ink focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-turquesa">
                        <x-icon name="x-mark" class="w-5 h-5" />
                    </button>
                </header>

                @if ($detail === null)
                    <div class="p-5">
                        <div role="alert" class="flex items-start gap-3 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                            <x-icon name="exclamation-triangle" class="w-5 h-5 shrink-0" />
                            <p class="font-medium">El barrio seleccionado ya no está disponible. Actualizá el mapa e intentá de nuevo.</p>
                        </div>
                    </div>
                @else
                    <div class="space-y-5 p-5">
                        {{-- Nivel de alerta --}}
                        <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
                            <span class="inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-sm font-bold {{ $detail->level->badgeClasses() }}">
                                <span class="h-2.5 w-2.5 rounded-full border {{ $detail->level->dotClasses() }}"></span>
                                {{ $detail->level->label() }}
                            </span>
                            @if ($detail->scorePercent())
                                <span class="text-sm text-ink-muted">Probabilidad predicha: <strong class="text-ink">{{ $detail->scorePercent() }}</strong></span>
                            @endif
                            <span class="text-xs text-ink-subtle">
                                {{ $detail->updatedAt ? 'Actualizado '.$detail->updatedAt->timezone(config('centinela.timezone'))->format('d/m/Y H:i') : 'Sin predicción sincronizada' }}
                            </span>
                        </div>

                        {{-- Consultas acumuladas --}}
                        <div class="grid grid-cols-2 gap-3">
                            <div class="rounded-xl border border-line bg-canvas px-4 py-3">
                                <p class="text-xs font-semibold text-ink-muted">Casos febriles (7 días)</p>
                                <p class="mt-1 text-2xl font-extrabold leading-none {{ $threshold > 0 && $detail->febrile7d >= $threshold ? 'text-warn' : 'text-ink' }}" data-detail="febrile">{{ $detail->febrile7d }}</p>
                                <p class="mt-1 text-[11px] text-ink-subtle">Umbral de alerta: {{ $threshold }}</p>
                            </div>
                            <div class="rounded-xl border border-line bg-canvas px-4 py-3">
                                <p class="text-xs font-semibold text-ink-muted">Consultas cerradas (7 días)</p>
                                <p class="mt-1 text-2xl font-extrabold leading-none text-ink" data-detail="consultations">{{ $detail->total7d }}</p>
                                <p class="mt-1 text-[11px] text-ink-subtle">Todas las patologías</p>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            {{-- Tendencia febril del barrio --}}
                            <div>
                                <h3 class="text-xs font-bold uppercase tracking-wider text-ink-muted">Tendencia febril</h3>
                                <x-febrile-trend :trend="$trend" height="h-16" class="mt-2" />
                            </div>

                            {{-- Clima reciente --}}
                            <div>
                                <h3 class="text-xs font-bold uppercase tracking-wider text-ink-muted">Clima reciente</h3>
                                @if ($weather->isEmpty())
                                    <p class="mt-2 text-xs text-ink-muted">Sin registros climáticos recientes.</p>
                                @else
                                    <ul class="mt-2 space-y-1 text-xs">
                                        @foreach ($weather as $day)
                                            <li class="flex justify-between gap-2" wire:key="detail-weather-{{ $day['date'] }}">
                                                <span class="text-ink">{{ $day['label'] }}</span>
                                                <span class="font-semibold text-ink">{{ $num($day['precipitation']) }} mm</span>
                                                <span class="text-ink-muted">{{ $num($day['temperature_max']) }}° / {{ $num($day['temperature_min']) }}°</span>
                                            </li>
                                        @endforeach
                                    </ul>
                                @endif
                                <p class="mt-2 rounded-lg px-2.5 py-1.5 text-[11px] {{ $rainfall['exceeded'] ? 'bg-amber-50 text-amber-900' : 'bg-canvas text-ink-muted' }}">
                                    Lluvia acumulada {{ $rainfall['days'] }} días: <strong>{{ $num($rainfall['total_mm']) }} mm</strong> (umbral {{ $num($rainfall['threshold_mm']) }} mm)
                                </p>
                            </div>
                        </div>

                        {{-- Recomendaciones operativas --}}
                        <div class="rounded-xl border border-line px-4 py-3">
                            <h3 class="text-xs font-bold uppercase tracking-wider text-ink-muted">Recomendaciones operativas</h3>
                            <ul class="mt-2 space-y-1.5 text-sm text-ink">
                                @foreach ($recommendations as $recommendation)
                                    <li class="flex items-start gap-2">
                                        <x-icon name="check-circle" class="mt-0.5 w-4 h-4 shrink-0 text-brand-turquesa" />
                                        <span>{{ $recommendation }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    </div>
                @endif

                <footer class="flex justify-end border-t border-line px-5 py-3">
                    <button type="button" wire:click="close"
                            class="rounded-lg border border-line px-4 py-2 text-sm font-semibold text-ink hover:bg-canvas focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-turquesa">
                        Cerrar
                    </button>
                </footer>
            </div>
        </div>
    @endif
</div>
