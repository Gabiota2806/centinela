{{-- CEN-59/CEN-64: barras SVG de casos febriles por día (sin librerías externas). --}}
@props(['trend', 'height' => 'h-20'])

@php
    $max = max(1, ...array_column($trend, 'count'));
    $total = array_sum(array_column($trend, 'count'));
    $step = 280 / max(1, count($trend));
@endphp

<div {{ $attributes }}>
    <svg viewBox="0 0 280 80" class="{{ $height }} w-full" role="img" preserveAspectRatio="none"
         aria-label="Casos febriles por día, últimos {{ count($trend) }} días: {{ $total }} en total">
        <line x1="0" y1="79.5" x2="280" y2="79.5" class="stroke-line" stroke-width="1" />
        @foreach ($trend as $i => $day)
            @php $h = $day['count'] > 0 ? max(4, round($day['count'] / $max * 74, 1)) : 1.5; @endphp
            <rect x="{{ round($i * $step + $step * 0.15, 1) }}" y="{{ 79 - $h }}" width="{{ round($step * 0.7, 1) }}" height="{{ $h }}" rx="2"
                  class="{{ $day['count'] > 0 ? 'fill-risk-mid' : 'fill-line' }}">
                <title>{{ $day['label'] }}: {{ $day['count'] }} {{ $day['count'] === 1 ? 'caso febril' : 'casos febriles' }}</title>
            </rect>
        @endforeach
    </svg>
    <div class="mt-1 flex justify-between text-[10px] text-ink-subtle">
        <span>{{ $trend[0]['label'] ?? '' }}</span>
        <span>{{ $total }} {{ $total === 1 ? 'caso' : 'casos' }}</span>
        <span>{{ $trend[count($trend) - 1]['label'] ?? '' }}</span>
    </div>
</div>
