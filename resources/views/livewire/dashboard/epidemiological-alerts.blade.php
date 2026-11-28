@php
    $num = fn (?float $v, int $d = 1) => $v === null ? '—' : number_format($v, $d, ',', '.');
    $bannerClasses = [
        'danger' => 'border-danger/30 bg-red-50 text-danger',
        'warn' => 'border-amber-200 bg-amber-50 text-amber-900',
        'info' => 'border-line bg-brand-50 text-brand-petroleo',
    ];
    $metricCards = [
        ['febrile', 'Casos febriles (7 días)', $metrics['febrile'], 'Dengue, SFI e IRA'],
        ['consultations', 'Consultas cerradas (7 días)', $metrics['consultations'], 'Todas las patologías'],
        ['high', 'Barrios en riesgo alto', $metrics['high'], 'Predicción del Hub analítico'],
    ];
@endphp

<section wire:poll.60s aria-labelledby="alerts-title" class="space-y-4">
    <div class="flex flex-wrap items-end justify-between gap-2">
        <div>
            <h2 id="alerts-title" class="text-lg font-extrabold text-ink">Alertas epidemiológicas</h2>
            <p class="text-xs text-ink-muted">Datos agregados por barrio, sin información personal (Ley N.º 25.326).</p>
        </div>
    </div>

    {{-- Banners de alerta preventiva --}}
    @if ($alerts !== [])
        <div class="space-y-2">
            @foreach ($alerts as $alert)
                <div role="{{ $alert['type'] === 'info' ? 'status' : 'alert' }}" data-alert="{{ $alert['type'] }}"
                     class="flex items-start gap-3 rounded-xl border px-4 py-3 text-sm {{ $bannerClasses[$alert['type']] }}">
                    @if ($alert['type'] === 'info')
                        <x-icon name="clock" class="mt-0.5 w-5 h-5 shrink-0" />
                    @else
                        <x-icon name="exclamation-triangle" class="mt-0.5 w-5 h-5 shrink-0" />
                    @endif
                    <div>
                        <p class="font-bold">{{ $alert['title'] }}</p>
                        <p class="mt-0.5 opacity-90">{{ $alert['message'] }}</p>
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    {{-- Métricas de los últimos 7 días --}}
    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        @foreach ($metricCards as [$key, $label, $value, $hint])
            <div class="rounded-2xl border border-line bg-white px-4 py-3 shadow-card">
                <p class="text-xs font-semibold text-ink-muted">{{ $label }}</p>
                <p class="mt-1 text-2xl font-extrabold leading-none text-ink" data-metric="{{ $key }}">{{ $value }}</p>
                <p class="mt-1 text-[11px] text-ink-subtle">{{ $hint }}</p>
            </div>
        @endforeach
        <div class="rounded-2xl border border-line bg-white px-4 py-3 shadow-card">
            <p class="text-xs font-semibold text-ink-muted">Última predicción</p>
            <p class="mt-1 text-base font-extrabold leading-tight text-ink">{{ $metrics['lastPrediction'] ?? 'Sin sincronizar' }}</p>
            <p class="mt-1 text-[11px] text-ink-subtle">Modelo Random Forest del Hub</p>
        </div>
    </div>

    <div class="grid grid-cols-1 gap-4 xl:grid-cols-3">
        {{-- Ranking de barrios por riesgo --}}
        <div class="rounded-2xl border border-line bg-white shadow-card xl:col-span-2">
            <div class="flex items-center justify-between gap-2 border-b border-line px-5 py-3">
                <h3 class="text-sm font-bold text-ink">Ranking de barrios por riesgo</h3>
                <span class="text-[11px] text-ink-muted">Clic en un barrio para ver el detalle</span>
            </div>

            @if ($ranking->isEmpty())
                <p class="px-5 py-6 text-sm text-ink-muted">No hay barrios cargados en el sistema.</p>
            @else
                <ol class="max-h-[26rem] divide-y divide-line overflow-y-auto">
                    @foreach ($ranking as $position => $barrio)
                        <li wire:key="risk-{{ $barrio->id }}">
                            <button type="button"
                                    wire:click="$dispatch('open-neighborhood-detail', { neighborhoodId: {{ $barrio->id }} })"
                                    class="flex w-full items-center gap-3 px-5 py-2.5 text-left hover:bg-canvas focus:outline-none focus-visible:bg-canvas focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-brand-turquesa">
                                <span class="w-6 shrink-0 text-xs font-bold text-ink-subtle">{{ $position + 1 }}</span>
                                <span class="h-3 w-3 shrink-0 rounded-sm border {{ $barrio->level->dotClasses() }}"></span>
                                <span class="min-w-0 flex-1">
                                    <span class="block truncate text-sm font-semibold text-ink">{{ $barrio->name }}</span>
                                    <span class="block text-[11px] text-ink-muted">
                                        {{ $barrio->febrile7d }} febriles · {{ $barrio->total7d }} consultas (7 días)
                                    </span>
                                </span>
                                @if ($barrio->scorePercent())
                                    <span class="hidden text-xs font-semibold text-ink-muted sm:inline">{{ $barrio->scorePercent() }}</span>
                                @endif
                                <span class="shrink-0 rounded-full border px-2 py-0.5 text-[11px] font-bold {{ $barrio->level->badgeClasses() }}">
                                    {{ $barrio->level->label() }}
                                </span>
                                <x-icon name="arrow-right" class="w-4 h-4 shrink-0 text-ink-subtle" />
                            </button>
                        </li>
                    @endforeach
                </ol>
            @endif
        </div>

        <div class="space-y-4">
            {{-- Tendencia febril de 14 días --}}
            <div class="rounded-2xl border border-line bg-white px-5 py-4 shadow-card">
                <div class="flex items-center justify-between gap-2">
                    <h3 class="text-sm font-bold text-ink">Tendencia febril</h3>
                    <span class="text-[11px] text-ink-muted">Últimos 14 días</span>
                </div>
                <svg viewBox="0 0 280 80" class="mt-3 h-20 w-full" role="img" preserveAspectRatio="none"
                     aria-label="Casos febriles por día, últimos 14 días: {{ $trendTotal }} en total">
                    <line x1="0" y1="79.5" x2="280" y2="79.5" class="stroke-line" stroke-width="1" />
                    @foreach ($trend as $i => $day)
                        @php $h = $day['count'] > 0 ? max(4, round($day['count'] / $trendMax * 74, 1)) : 1.5; @endphp
                        <rect x="{{ $i * 20 + 3 }}" y="{{ 79 - $h }}" width="14" height="{{ $h }}" rx="2"
                              class="{{ $day['count'] > 0 ? 'fill-risk-mid' : 'fill-line' }}">
                            <title>{{ $day['label'] }}: {{ $day['count'] }} {{ $day['count'] === 1 ? 'caso febril' : 'casos febriles' }}</title>
                        </rect>
                    @endforeach
                </svg>
                <div class="mt-1 flex justify-between text-[10px] text-ink-subtle">
                    <span>{{ $trend[0]['label'] }}</span>
                    <span>{{ $trendTotal }} casos</span>
                    <span>{{ $trend[count($trend) - 1]['label'] }}</span>
                </div>
            </div>

            {{-- Resumen climático (Open-Meteo) --}}
            <div class="rounded-2xl border border-line bg-white px-5 py-4 shadow-card">
                <div class="flex items-center justify-between gap-2">
                    <h3 class="flex items-center gap-1.5 text-sm font-bold text-ink">
                        <svg class="h-4 w-4 text-brand-turquesa" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M4 14.899A7 7 0 1 1 15.71 8h1.79a4.5 4.5 0 0 1 2.5 8.242" /><path d="M16 14v6" /><path d="M8 14v6" /><path d="M12 16v6" />
                        </svg>
                        Clima reciente
                    </h3>
                    <span class="text-[11px] text-ink-muted">Formosa Capital</span>
                </div>

                <p class="mt-2 rounded-lg px-3 py-2 text-xs {{ $rainfall['exceeded'] ? 'bg-amber-50 text-amber-900' : 'bg-canvas text-ink-muted' }}">
                    Acumulado {{ $rainfall['days'] }} días: <strong>{{ $num($rainfall['total_mm']) }} mm</strong>
                    · umbral {{ $num($rainfall['threshold_mm']) }} mm
                </p>

                @if ($weather->isEmpty())
                    <p class="mt-3 text-xs text-ink-muted">Sin registros climáticos de los últimos 7 días (la ingesta diaria de Open-Meteo todavía no corrió).</p>
                @else
                    <table class="mt-3 w-full text-xs">
                        <thead>
                            <tr class="text-left text-ink-subtle">
                                <th class="pb-1 font-semibold">Día</th>
                                <th class="pb-1 text-right font-semibold">Lluvia</th>
                                <th class="pb-1 text-right font-semibold">Máx / Mín</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            @foreach ($weather as $day)
                                <tr wire:key="weather-{{ $day['date'] }}">
                                    <td class="py-1 text-ink">{{ $day['label'] }}</td>
                                    <td class="py-1 text-right font-semibold {{ $day['precipitation'] >= $settings['rain_threshold_mm'] ? 'text-warn' : 'text-ink' }}">{{ $num($day['precipitation']) }} mm</td>
                                    <td class="py-1 text-right text-ink-muted">{{ $num($day['temperature_max']) }}° / {{ $num($day['temperature_min']) }}°</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </div>
        </div>
    </div>
</section>
