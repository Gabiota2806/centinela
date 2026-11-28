{{-- CEN-59/CEN-64: barras SVG de casos febriles por día (sin librerías externas). --}}
@props(['trend', 'height' => 'h-20'])

@php
    $max = max(1, ...array_column($trend, 'count'));
    $total = array_sum(array_column($trend, 'count'));
    $step = 280 / max(1, count($trend));
    $summary = $total.' '.($total === 1 ? 'caso' : 'casos');
    $tip = fn (array $day) => $day['label'].': '.$day['count'].' '.($day['count'] === 1 ? 'caso febril' : 'casos febriles');
@endphp

<div {{ $attributes }} x-data="{ tip: null }" x-on:mouseleave="tip = null">
    <svg viewBox="0 0 280 80" class="{{ $height }} w-full" role="img" preserveAspectRatio="none"
         aria-label="Casos febriles por día, últimos {{ count($trend) }} días: {{ $total }} en total">
        <line x1="0" y1="79.5" x2="280" y2="79.5" class="stroke-line" stroke-width="1" />
        @foreach ($trend as $i => $day)
            @php $h = $day['count'] > 0 ? max(4, round($day['count'] / $max * 74, 1)) : 1.5; @endphp
            <g data-trend-day="{{ $day['label'] }}" class="cursor-pointer"
               x-on:mouseenter="tip = @js($tip($day))" x-on:click="tip = @js($tip($day))">
                {{-- Zona de contacto de toda la columna para que los días sin casos también respondan --}}
                <rect x="{{ round($i * $step, 1) }}" y="0" width="{{ round($step, 1) }}" height="80" fill="transparent" />
                <rect x="{{ round($i * $step + $step * 0.15, 1) }}" y="{{ 79 - $h }}" width="{{ round($step * 0.7, 1) }}" height="{{ $h }}" rx="2"
                      class="{{ $day['count'] > 0 ? 'fill-risk-mid' : 'fill-line' }}"
                      x-bind:class="tip === @js($tip($day)) && 'opacity-70'">
                    <title>{{ $tip($day) }}</title>
                </rect>
            </g>
        @endforeach
    </svg>
    <div class="mt-1 flex justify-between gap-2 text-[10px] text-ink-subtle">
        <span>{{ $trend[0]['label'] ?? '' }}</span>
        <span data-trend-tip aria-live="polite" class="text-center" x-bind:class="tip && 'font-semibold text-ink'"
              x-text="tip ?? @js($summary)">{{ $summary }}</span>
        <span>{{ $trend[count($trend) - 1]['label'] ?? '' }}</span>
    </div>
</div>
