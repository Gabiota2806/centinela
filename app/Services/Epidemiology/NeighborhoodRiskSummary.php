<?php

declare(strict_types=1);

namespace App\Services\Epidemiology;

use App\Enums\ConsultationStatus;
use App\Enums\PresumptiveDiagnosis;
use App\Enums\RiskLevel;
use App\Models\EpidemiologySetting;
use App\Models\WeatherRecord;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * CEN-59: agregados epidemiológicos por barrio para el panel de alertas y el
 * detalle del mapa (docs/specs/geo/spec.md RF-GEO-10 y RF-GEO-12).
 *
 * Todas las métricas se calculan con consultas agrupadas (cantidad fija de
 * queries, sin N+1) y solo exponen conteos por barrio: nunca datos personales.
 */
class NeighborhoodRiskSummary
{
    public const WINDOW_DAYS = 7;

    public const TREND_DAYS = 14;

    public const WEATHER_DAYS = 7;

    /** @var array{rain_threshold_mm: float, time_lag_days: int, febrile_alert_threshold: int, high_risk_probability: float}|null */
    private ?array $settings = null;

    /** @var Collection<int, NeighborhoodRisk>|null */
    private ?Collection $ranking = null;

    /** @var array{total_mm: float, days: int, threshold_mm: float, exceeded: bool}|null */
    private ?array $rainfall = null;

    /**
     * @return array{rain_threshold_mm: float, time_lag_days: int, febrile_alert_threshold: int, high_risk_probability: float}
     */
    public function settings(): array
    {
        if ($this->settings !== null) {
            return $this->settings;
        }

        // Mismo registro vigente que EpidemiologySetting::current(), sin crearlo desde una lectura del panel.
        $row = EpidemiologySetting::query()->orderBy('id')->first();

        return $this->settings = [
            'rain_threshold_mm' => $row?->rain_threshold_mm ?? EpidemiologySetting::DEFAULT_RAIN_THRESHOLD_MM,
            'time_lag_days' => $row?->time_lag_days ?? EpidemiologySetting::DEFAULT_TIME_LAG_DAYS,
            'febrile_alert_threshold' => $row?->febrile_alert_threshold ?? EpidemiologySetting::DEFAULT_FEBRILE_ALERT_THRESHOLD,
            'high_risk_probability' => $row?->high_risk_probability ?? EpidemiologySetting::DEFAULT_HIGH_RISK_PROBABILITY,
        ];
    }

    /**
     * Diagnósticos febriles de vigilancia (docs/specs/00_contracts.md §5.1).
     *
     * @return list<string>
     */
    public static function febrileDiagnoses(): array
    {
        return array_values(array_map(
            fn (PresumptiveDiagnosis $diagnosis) => $diagnosis->value,
            array_filter(PresumptiveDiagnosis::cases(), fn (PresumptiveDiagnosis $diagnosis) => $diagnosis->isFebrile()),
        ));
    }

    /**
     * Barrios ordenados por nivel de riesgo, probabilidad, casos febriles y nombre.
     *
     * @return Collection<int, NeighborhoodRisk>
     */
    public function ranking(): Collection
    {
        return $this->ranking ??= $this->query()->get()
            ->map(fn (object $row) => $this->toRisk($row))
            ->sort(fn (NeighborhoodRisk $a, NeighborhoodRisk $b) => [$b->level->weight(), $b->score ?? -1, $b->febrile7d, $a->name]
                <=> [$a->level->weight(), $a->score ?? -1, $a->febrile7d, $b->name])
            ->values();
    }

    public function find(int $id): ?NeighborhoodRisk
    {
        if ($this->ranking !== null) {
            return $this->ranking->firstWhere('id', $id);
        }

        $row = $this->query()->where('neighborhoods.id', $id)->first();

        return $row === null ? null : $this->toRisk($row);
    }

    /**
     * Casos febriles por día (hora local del CAPS) de los últimos 14 días.
     *
     * @return list<array{date: string, label: string, count: int}>
     */
    public function febrileTrend(?int $neighborhoodId = null): array
    {
        $tz = (string) config('centinela.timezone');
        $today = CarbonImmutable::now($tz)->startOfDay();
        $from = $today->subDays(self::TREND_DAYS - 1);

        $counts = $this->closedConsultations($from->utc())
            ->whereIn('consultations.diagnosis', self::febrileDiagnoses())
            ->when($neighborhoodId !== null, fn (Builder $q) => $q->where('patients.neighborhood_id', $neighborhoodId))
            ->selectRaw("to_char((consultations.completed_at AT TIME ZONE 'UTC') AT TIME ZONE ?, 'YYYY-MM-DD') as day, count(*) as total", [$tz])
            ->groupBy('day')
            ->pluck('total', 'day');

        $trend = [];
        for ($day = $from; $day->lte($today); $day = $day->addDay()) {
            $trend[] = [
                'date' => $day->toDateString(),
                'label' => $day->format('d/m'),
                'count' => (int) ($counts[$day->toDateString()] ?? 0),
            ];
        }

        return $trend;
    }

    /**
     * Resumen climático de los últimos 7 días (Open-Meteo, Formosa Capital).
     *
     * @return Collection<int, array{date: string, label: string, temperature_max: ?float, temperature_min: ?float, precipitation: float, humidity: ?float}>
     */
    public function weather(): Collection
    {
        $today = CarbonImmutable::now((string) config('centinela.timezone'));

        return WeatherRecord::query()
            ->whereDate('recorded_date', '>=', $today->subDays(self::WEATHER_DAYS - 1)->toDateString())
            ->whereDate('recorded_date', '<=', $today->toDateString())
            ->orderBy('recorded_date')
            ->get()
            ->map(fn (WeatherRecord $record) => [
                'date' => $record->recorded_date->toDateString(),
                'label' => $record->recorded_date->format('d/m'),
                'temperature_max' => $record->temperature_max,
                'temperature_min' => $record->temperature_min,
                'precipitation' => (float) $record->precipitation_sum,
                'humidity' => $record->relative_humidity_mean,
            ])
            ->values();
    }

    /**
     * Lluvia acumulada en la ventana de desfase lluvia-casos (time_lag_days).
     *
     * @return array{total_mm: float, days: int, threshold_mm: float, exceeded: bool}
     */
    public function rainfall(): array
    {
        if ($this->rainfall !== null) {
            return $this->rainfall;
        }

        $settings = $this->settings();
        $today = CarbonImmutable::now((string) config('centinela.timezone'));

        $total = round((float) WeatherRecord::query()
            ->whereDate('recorded_date', '>=', $today->subDays($settings['time_lag_days'] - 1)->toDateString())
            ->whereDate('recorded_date', '<=', $today->toDateString())
            ->sum('precipitation_sum'), 2);

        return $this->rainfall = [
            'total_mm' => $total,
            'days' => $settings['time_lag_days'],
            'threshold_mm' => $settings['rain_threshold_mm'],
            'exceeded' => $total >= $settings['rain_threshold_mm'],
        ];
    }

    /**
     * Banners de alerta preventiva para la dirección del CAPS.
     *
     * @return list<array{type: 'danger'|'warn'|'info', title: string, message: string}>
     */
    public function alerts(): array
    {
        $ranking = $this->ranking();
        $settings = $this->settings();
        $alerts = [];

        $high = $ranking->filter(fn (NeighborhoodRisk $n) => $n->level === RiskLevel::HIGH);
        if ($high->isNotEmpty()) {
            $alerts[] = [
                'type' => 'danger',
                'title' => trans_choice('{1} 1 barrio en riesgo alto de brote|[2,*] :count barrios en riesgo alto de brote', $high->count()),
                'message' => $this->names($high).'. Activar bloqueo de foco y reforzar la guardia febril.',
            ];
        }

        $threshold = $settings['febrile_alert_threshold'];
        $febrile = $ranking->filter(fn (NeighborhoodRisk $n) => $threshold > 0 && $n->febrile7d >= $threshold)
            ->sortByDesc('febrile7d');
        if ($febrile->isNotEmpty()) {
            $alerts[] = [
                'type' => 'warn',
                'title' => "Casos febriles sobre el umbral ({$threshold} en ".self::WINDOW_DAYS.' días)',
                'message' => $febrile->map(fn (NeighborhoodRisk $n) => "{$n->name} ({$n->febrile7d})")->implode(', ')
                    .'. Evaluar búsqueda activa de casos y notificación epidemiológica.',
            ];
        }

        $rain = $this->rainfall();
        if ($rain['exceeded']) {
            $alerts[] = [
                'type' => 'warn',
                'title' => 'Lluvias por encima del umbral',
                'message' => sprintf(
                    'Se acumularon %s mm en los últimos %d días (umbral %s mm). Es esperable un aumento de casos febriles en 7 a 14 días.',
                    $this->mm($rain['total_mm']),
                    $rain['days'],
                    $this->mm($rain['threshold_mm']),
                ),
            ];
        }

        if ($ranking->isNotEmpty() && $ranking->every(fn (NeighborhoodRisk $n) => $n->updatedAt === null)) {
            $alerts[] = [
                'type' => 'info',
                'title' => 'Todavía no hay predicciones sincronizadas del Hub analítico',
                'message' => 'El riesgo de los barrios se muestra como Bajo hasta la primera sincronización.',
            ];
        }

        return $alerts;
    }

    /**
     * Recomendaciones operativas para el barrio según riesgo, casos y lluvia.
     *
     * @return list<string>
     */
    public function recommendations(NeighborhoodRisk $neighborhood): array
    {
        $recommendations = match ($neighborhood->level) {
            RiskLevel::HIGH => [
                'Activar bloqueo de foco: descacharrado y control vectorial coordinado con Saneamiento Ambiental.',
                'Reforzar la guardia febril y priorizar la evaluación de síndromes febriles en triage.',
                'Notificar los casos sospechosos de dengue al sistema de vigilancia epidemiológica.',
            ],
            RiskLevel::MODERATE => [
                'Intensificar la vigilancia de casos febriles provenientes del barrio.',
                'Coordinar jornadas de descacharrado y educación comunitaria sobre prevención del dengue.',
            ],
            RiskLevel::LOW => [
                'Mantener la vigilancia de rutina y el registro completo de diagnósticos presuntivos.',
            ],
        };

        $threshold = $this->settings()['febrile_alert_threshold'];
        if ($threshold > 0 && $neighborhood->febrile7d >= $threshold) {
            $recommendations[] = "Superó el umbral de {$threshold} casos febriles en ".self::WINDOW_DAYS.' días: realizar búsqueda activa de casos en el barrio.';
        }

        if ($this->rainfall()['exceeded']) {
            $recommendations[] = 'Lluvias recientes elevadas: reforzar la eliminación de criaderos de mosquitos en los próximos días.';
        }

        return $recommendations;
    }

    /**
     * Barrios con sus conteos de consultas cerradas de los últimos 7 días.
     */
    private function query(): Builder
    {
        $febrile = self::febrileDiagnoses();

        $counts = $this->closedConsultations(CarbonImmutable::now()->subDays(self::WINDOW_DAYS))
            ->groupBy('patients.neighborhood_id')
            ->select('patients.neighborhood_id')
            ->selectRaw('count(*) as total_7d')
            ->selectRaw(
                'count(*) filter (where consultations.diagnosis in ('.implode(', ', array_fill(0, count($febrile), '?')).')) as febrile_7d',
                $febrile,
            );

        return DB::table('neighborhoods')
            ->leftJoinSub($counts, 'c', 'c.neighborhood_id', '=', 'neighborhoods.id')
            ->select([
                'neighborhoods.id', 'neighborhoods.name', 'neighborhoods.risk_level',
                'neighborhoods.risk_score', 'neighborhoods.risk_updated_at',
            ])
            ->selectRaw('coalesce(c.total_7d, 0) as total_7d, coalesce(c.febrile_7d, 0) as febrile_7d');
    }

    private function closedConsultations(CarbonImmutable $since): Builder
    {
        return DB::table('consultations')
            ->join('triages', 'triages.id', '=', 'consultations.triage_id')
            ->join('patients', 'patients.id', '=', 'triages.patient_id')
            ->whereIn('consultations.status', [ConsultationStatus::COMPLETED->value, ConsultationStatus::REFERRED_SIPEC->value])
            ->where('consultations.completed_at', '>=', $since->utc()->toDateTimeString());
    }

    private function toRisk(object $row): NeighborhoodRisk
    {
        return new NeighborhoodRisk(
            id: (int) $row->id,
            name: (string) $row->name,
            level: RiskLevel::fromRaw($row->risk_level),
            score: $row->risk_score === null ? null : (float) $row->risk_score,
            updatedAt: $row->risk_updated_at === null ? null : CarbonImmutable::parse($row->risk_updated_at, 'UTC'),
            febrile7d: (int) $row->febrile_7d,
            total7d: (int) $row->total_7d,
        );
    }

    /**
     * @param  Collection<int, NeighborhoodRisk>  $neighborhoods
     */
    private function names(Collection $neighborhoods, int $max = 4): string
    {
        $names = $neighborhoods->take($max)->pluck('name')->implode(', ');
        $rest = $neighborhoods->count() - $max;

        return $rest > 0 ? "{$names} y {$rest} más" : $names;
    }

    private function mm(float $value): string
    {
        return rtrim(rtrim(number_format($value, 1, ',', '.'), '0'), ',');
    }
}
