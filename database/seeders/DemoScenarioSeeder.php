<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\ConsultationStatus;
use App\Enums\OutboxTelemetryStatus;
use App\Enums\PresumptiveDiagnosis;
use App\Enums\TriagePriority;
use App\Enums\TriageStatus;
use App\Models\Consultation;
use App\Models\EpidemiologySetting;
use App\Models\Neighborhood;
use App\Models\Patient;
use App\Models\Triage;
use App\Models\TriageAuditLog;
use App\Models\User;
use App\Models\WeatherRecord;
use App\Services\Telemetry\AnonymizerService;
use App\Services\Weather\OpenMeteoService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * CEN-68: seeder determinístico, idempotente y sin Faker que prepara el entorno
 * epidemiológico y de guardia 100% offline para la demostración presencial ante el tribunal.
 *
 * Todos los pacientes, DNI (rango 90000001–90100100), teléfonos y domicilios son
 * estrictamente ficticios para demostración académica.
 */
class DemoScenarioSeeder extends Seeder
{
    /**
     * Focos prioritarios simulados de riesgo alto (nombres oficiales de Formosa Capital).
     *
     * @var array<string, float>
     */
    private const HIGH_RISK_NEIGHBORHOODS = [
        'San Miguel' => 0.9140,
        'Circuito Cinco' => 0.8760,
        'Namqom' => 0.8510,
        'La Nueva Formosa' => 0.8240,
        'San Francisco' => 0.7980,
        'Eva Perón' => 0.7820,
        'Antenor Gauna' => 0.7640,
        'El Pucú' => 0.7410,
    ];

    /**
     * Anillo de transición periurbana en riesgo moderado.
     *
     * @var array<string, float>
     */
    private const MODERATE_RISK_NEIGHBORHOODS = [
        'República Argentina' => 0.6350,
        'Simón Bolívar' => 0.6080,
        'Guadalupe' => 0.5840,
        'Villa del Carmen' => 0.5590,
        'San Antonio' => 0.5310,
        'Villa Lourdes' => 0.5040,
        'Juan Domingo Perón' => 0.4820,
        'Fontana' => 0.4610,
        'San Pedro' => 0.4450,
        'Don Bosco' => 0.4320,
        'Independencia' => 0.4190,
        'La Paz' => 0.4080,
    ];

    /**
     * Serie climática subtropical determinística de 14 días (daysAgo => [tMax, tMin, rainMm, humidity]).
     * Incluye evento pluvial acumulado de 121,2 mm en la ventana de 10 días (y 49,7 mm en 7 días),
     * superando el umbral de 40 mm para activar alertas climáticas en modo offline.
     *
     * @var array<int, array{0: float, 1: float, 2: float, 3: float}>
     */
    private const WEATHER_SERIES_14D = [
        13 => [31.2, 20.8, 3.2, 68.0],
        12 => [32.0, 21.4, 0.0, 66.0],
        11 => [33.1, 22.1, 8.4, 73.0],
        10 => [31.8, 21.6, 4.0, 75.0],
        9 => [30.4, 21.9, 18.4, 83.0],
        8 => [29.6, 22.2, 24.6, 87.0],
        7 => [30.1, 22.4, 28.5, 89.0],
        6 => [31.5, 22.8, 19.2, 85.0],
        5 => [32.9, 23.1, 14.8, 82.0],
        4 => [33.8, 23.4, 0.0, 77.0],
        3 => [34.2, 23.9, 9.5, 81.0],
        2 => [34.9, 24.2, 0.0, 78.0],
        1 => [35.4, 24.5, 6.2, 80.0],
        0 => [35.8, 24.7, 0.0, 79.0],
    ];

    /** @var list<string> */
    private const FICTIONAL_FIRST_NAMES = [
        'Esteban', 'Natalia', 'Damián', 'Lorena', 'Fabián',
        'Silvina', 'Gustavo', 'Carina', 'Rodolfo', 'Andrea',
        'Claudio', 'Verónica', 'Sergio', 'Paola', 'Leandro',
        'Mariela', 'Cristian', 'Gabriela', 'Hernán', 'Marcela',
    ];

    /** @var list<string> */
    private const FICTIONAL_LAST_NAMES = [
        'Benítez', 'Maidana', 'Cardozo', 'Galeano', 'Duarte',
        'Ríos', 'Acosta', 'Báez', 'Vega', 'Salinas',
        'Mendoza', 'Ledesma', 'Cáceres', 'Peralta', 'Coronel',
        'Escobar', 'Sosa', 'Molina', 'Aguirre', 'Ferreyra',
    ];

    public function run(): void
    {
        $this->call(DemoSeeder::class);

        $timezone = (string) config('centinela.timezone', 'America/Argentina/Cordoba');
        $nowLocal = CarbonImmutable::now($timezone);
        $nowUtc = $nowLocal->utc();

        $admission = User::query()->where('email', 'admision@centinela.local')->firstOrFail();
        $triageNurse = User::query()->where('email', 'triage@centinela.local')->firstOrFail();
        $doctor = User::query()->where('email', 'medico@centinela.local')->firstOrFail();
        $director = User::query()->where('email', 'director@centinela.local')->firstOrFail();

        $this->seedEpidemiologySettings($director);
        $this->seedWeatherSeries($nowLocal);

        $neighborhoodsByName = $this->seedNeighborhoodRiskProfile($nowUtc);

        $this->seedHistoricalConsultations(
            $neighborhoodsByName,
            $admission,
            $triageNurse,
            $doctor,
            $nowLocal,
        );

        $this->seedActiveEmergencyQueue(
            $neighborhoodsByName,
            $admission,
            $triageNurse,
            $nowUtc,
        );

        $this->seedRecurringDemoPatient(
            $neighborhoodsByName,
            $admission,
            $doctor,
            $nowLocal,
        );
    }

    private function seedEpidemiologySettings(User $director): void
    {
        $setting = EpidemiologySetting::current();
        $setting->update([
            'rain_threshold_mm' => EpidemiologySetting::DEFAULT_RAIN_THRESHOLD_MM,
            'time_lag_days' => EpidemiologySetting::DEFAULT_TIME_LAG_DAYS,
            'febrile_alert_threshold' => EpidemiologySetting::DEFAULT_FEBRILE_ALERT_THRESHOLD,
            'high_risk_probability' => EpidemiologySetting::DEFAULT_HIGH_RISK_PROBABILITY,
            'updated_by' => $director->id,
        ]);
    }

    private function seedWeatherSeries(CarbonImmutable $nowLocal): void
    {
        $today = $nowLocal->startOfDay();

        foreach (self::WEATHER_SERIES_14D as $daysAgo => [$tempMax, $tempMin, $rainMm, $humidity]) {
            $dateString = $today->subDays($daysAgo)->toDateString();

            WeatherRecord::query()->updateOrCreate(
                ['recorded_date' => $dateString],
                [
                    'latitude' => -26.1800,
                    'longitude' => -58.1700,
                    'temperature_max' => $tempMax,
                    'temperature_min' => $tempMin,
                    'precipitation_sum' => $rainMm,
                    'relative_humidity_mean' => $humidity,
                    'source' => 'demo-offline',
                    'raw_payload' => [
                        'date' => $dateString,
                        'mode' => 'demo-offline',
                        'temperature_2m_max' => $tempMax,
                        'temperature_2m_min' => $tempMin,
                        'precipitation_sum' => $rainMm,
                        'relative_humidity_2m_mean' => $humidity,
                    ],
                ],
            );
        }

        app(OpenMeteoService::class)->refreshContingencyCache();
    }

    /**
     * @return array<string, Neighborhood>
     */
    private function seedNeighborhoodRiskProfile(CarbonImmutable $nowUtc): array
    {
        $updatedAt = $nowUtc->subMinutes(18);
        $neighborhoods = Neighborhood::query()->orderBy('id')->get();
        $byName = [];

        DB::transaction(function () use ($neighborhoods, $updatedAt, &$byName): void {
            foreach ($neighborhoods as $neighborhood) {
                $name = $neighborhood->name;
                $byName[$name] = $neighborhood;

                if (array_key_exists($name, self::HIGH_RISK_NEIGHBORHOODS)) {
                    $riskLevel = 'high';
                    $riskScore = self::HIGH_RISK_NEIGHBORHOODS[$name];
                } elseif (array_key_exists($name, self::MODERATE_RISK_NEIGHBORHOODS)) {
                    $riskLevel = 'moderate';
                    $riskScore = self::MODERATE_RISK_NEIGHBORHOODS[$name];
                } else {
                    $riskLevel = 'low';
                    $riskScore = round(0.0700 + (($neighborhood->id % 13) * 0.0110), 4);
                }

                $neighborhood->forceFill([
                    'risk_level' => $riskLevel,
                    'risk_score' => $riskScore,
                    'risk_updated_at' => $updatedAt,
                ])->save();
            }
        });

        return $byName;
    }

    /**
     * Siembra 44 episodios históricos cerrados en los últimos 13 días con curva febril ascendente
     * post-lluvias, 1 derivación SIPEC con auditoría Clinical Override y eventos Outbox disociados.
     *
     * @param  array<string, Neighborhood>  $neighborhoodsByName
     */
    private function seedHistoricalConsultations(
        array $neighborhoodsByName,
        User $admission,
        User $triageNurse,
        User $doctor,
        CarbonImmutable $nowLocal,
    ): void {
        /** @var list<array{barrio: string, days_ago: int, hour: int, diagnosis: PresumptiveDiagnosis, priority: TriagePriority, temp: float, outcome: ConsultationStatus, pending_outbox: bool, override: bool}> $episodes */
        $episodes = [
            // San Miguel: 8 febriles en 7d (+2 en semana previa) + 2 no febriles = foco principal
            ['barrio' => 'San Miguel', 'days_ago' => 11, 'hour' => 10, 'diagnosis' => PresumptiveDiagnosis::SINDROME_FEBRIL_INESPECIFICO, 'priority' => TriagePriority::YELLOW, 'temp' => 38.7, 'outcome' => ConsultationStatus::COMPLETED, 'pending_outbox' => false, 'override' => false],
            ['barrio' => 'San Miguel', 'days_ago' => 9, 'hour' => 11, 'diagnosis' => PresumptiveDiagnosis::SOSPECHA_DENGUE, 'priority' => TriagePriority::YELLOW, 'temp' => 39.1, 'outcome' => ConsultationStatus::COMPLETED, 'pending_outbox' => false, 'override' => false],
            ['barrio' => 'San Miguel', 'days_ago' => 6, 'hour' => 9, 'diagnosis' => PresumptiveDiagnosis::SINDROME_FEBRIL_INESPECIFICO, 'priority' => TriagePriority::YELLOW, 'temp' => 38.8, 'outcome' => ConsultationStatus::COMPLETED, 'pending_outbox' => false, 'override' => false],
            ['barrio' => 'San Miguel', 'days_ago' => 5, 'hour' => 14, 'diagnosis' => PresumptiveDiagnosis::SOSPECHA_DENGUE, 'priority' => TriagePriority::YELLOW, 'temp' => 39.3, 'outcome' => ConsultationStatus::COMPLETED, 'pending_outbox' => false, 'override' => false],
            ['barrio' => 'San Miguel', 'days_ago' => 4, 'hour' => 10, 'diagnosis' => PresumptiveDiagnosis::IRA, 'priority' => TriagePriority::GREEN, 'temp' => 38.1, 'outcome' => ConsultationStatus::COMPLETED, 'pending_outbox' => false, 'override' => false],
            ['barrio' => 'San Miguel', 'days_ago' => 3, 'hour' => 16, 'diagnosis' => PresumptiveDiagnosis::SOSPECHA_DENGUE, 'priority' => TriagePriority::YELLOW, 'temp' => 39.4, 'outcome' => ConsultationStatus::COMPLETED, 'pending_outbox' => false, 'override' => false],
            ['barrio' => 'San Miguel', 'days_ago' => 2, 'hour' => 9, 'diagnosis' => PresumptiveDiagnosis::SOSPECHA_DENGUE, 'priority' => TriagePriority::ORANGE, 'temp' => 39.8, 'outcome' => ConsultationStatus::COMPLETED, 'pending_outbox' => false, 'override' => false],
            ['barrio' => 'San Miguel', 'days_ago' => 1, 'hour' => 11, 'diagnosis' => PresumptiveDiagnosis::SINDROME_FEBRIL_INESPECIFICO, 'priority' => TriagePriority::YELLOW, 'temp' => 39.0, 'outcome' => ConsultationStatus::COMPLETED, 'pending_outbox' => false, 'override' => false],
            ['barrio' => 'San Miguel', 'days_ago' => 1, 'hour' => 17, 'diagnosis' => PresumptiveDiagnosis::SOSPECHA_DENGUE, 'priority' => TriagePriority::YELLOW, 'temp' => 39.5, 'outcome' => ConsultationStatus::COMPLETED, 'pending_outbox' => false, 'override' => false],
            ['barrio' => 'San Miguel', 'days_ago' => 0, 'hour' => 9, 'diagnosis' => PresumptiveDiagnosis::SOSPECHA_DENGUE, 'priority' => TriagePriority::YELLOW, 'temp' => 39.3, 'outcome' => ConsultationStatus::COMPLETED, 'pending_outbox' => true, 'override' => false],
            ['barrio' => 'San Miguel', 'days_ago' => 4, 'hour' => 15, 'diagnosis' => PresumptiveDiagnosis::HIPERTENSION_CARDIOVASCULAR, 'priority' => TriagePriority::GREEN, 'temp' => 36.5, 'outcome' => ConsultationStatus::COMPLETED, 'pending_outbox' => false, 'override' => false],
            ['barrio' => 'San Miguel', 'days_ago' => 2, 'hour' => 15, 'diagnosis' => PresumptiveDiagnosis::GASTROENTERITIS, 'priority' => TriagePriority::GREEN, 'temp' => 37.1, 'outcome' => ConsultationStatus::COMPLETED, 'pending_outbox' => false, 'override' => false],

            // Circuito Cinco: 6 febriles en 7d (+1 semana previa) + 2 no febriles
            ['barrio' => 'Circuito Cinco', 'days_ago' => 10, 'hour' => 12, 'diagnosis' => PresumptiveDiagnosis::IRA, 'priority' => TriagePriority::GREEN, 'temp' => 38.0, 'outcome' => ConsultationStatus::COMPLETED, 'pending_outbox' => false, 'override' => false],
            ['barrio' => 'Circuito Cinco', 'days_ago' => 5, 'hour' => 10, 'diagnosis' => PresumptiveDiagnosis::SINDROME_FEBRIL_INESPECIFICO, 'priority' => TriagePriority::YELLOW, 'temp' => 38.9, 'outcome' => ConsultationStatus::COMPLETED, 'pending_outbox' => false, 'override' => false],
            ['barrio' => 'Circuito Cinco', 'days_ago' => 4, 'hour' => 11, 'diagnosis' => PresumptiveDiagnosis::SOSPECHA_DENGUE, 'priority' => TriagePriority::YELLOW, 'temp' => 39.2, 'outcome' => ConsultationStatus::COMPLETED, 'pending_outbox' => false, 'override' => false],
            ['barrio' => 'Circuito Cinco', 'days_ago' => 3, 'hour' => 14, 'diagnosis' => PresumptiveDiagnosis::SOSPECHA_DENGUE, 'priority' => TriagePriority::YELLOW, 'temp' => 39.5, 'outcome' => ConsultationStatus::COMPLETED, 'pending_outbox' => false, 'override' => false],
            ['barrio' => 'Circuito Cinco', 'days_ago' => 2, 'hour' => 10, 'diagnosis' => PresumptiveDiagnosis::SINDROME_FEBRIL_INESPECIFICO, 'priority' => TriagePriority::YELLOW, 'temp' => 38.8, 'outcome' => ConsultationStatus::COMPLETED, 'pending_outbox' => false, 'override' => false],
            ['barrio' => 'Circuito Cinco', 'days_ago' => 1, 'hour' => 13, 'diagnosis' => PresumptiveDiagnosis::SOSPECHA_DENGUE, 'priority' => TriagePriority::YELLOW, 'temp' => 39.4, 'outcome' => ConsultationStatus::COMPLETED, 'pending_outbox' => false, 'override' => false],
            ['barrio' => 'Circuito Cinco', 'days_ago' => 0, 'hour' => 10, 'diagnosis' => PresumptiveDiagnosis::SOSPECHA_DENGUE, 'priority' => TriagePriority::YELLOW, 'temp' => 39.2, 'outcome' => ConsultationStatus::COMPLETED, 'pending_outbox' => true, 'override' => false],
            ['barrio' => 'Circuito Cinco', 'days_ago' => 3, 'hour' => 17, 'diagnosis' => PresumptiveDiagnosis::TRAUMATISMO_HERIDA, 'priority' => TriagePriority::GREEN, 'temp' => 36.6, 'outcome' => ConsultationStatus::COMPLETED, 'pending_outbox' => false, 'override' => false],
            ['barrio' => 'Circuito Cinco', 'days_ago' => 1, 'hour' => 16, 'diagnosis' => PresumptiveDiagnosis::OTRO_CLINICO, 'priority' => TriagePriority::BLUE, 'temp' => 36.4, 'outcome' => ConsultationStatus::COMPLETED, 'pending_outbox' => false, 'override' => false],

            // Namqom: 5 febriles en 7d (incluye derivación SIPEC + Clinical Override auditado) + 1 previa + 1 no febril
            ['barrio' => 'Namqom', 'days_ago' => 8, 'hour' => 15, 'diagnosis' => PresumptiveDiagnosis::SINDROME_FEBRIL_INESPECIFICO, 'priority' => TriagePriority::YELLOW, 'temp' => 38.6, 'outcome' => ConsultationStatus::COMPLETED, 'pending_outbox' => false, 'override' => false],
            ['barrio' => 'Namqom', 'days_ago' => 5, 'hour' => 16, 'diagnosis' => PresumptiveDiagnosis::IRA, 'priority' => TriagePriority::GREEN, 'temp' => 38.2, 'outcome' => ConsultationStatus::COMPLETED, 'pending_outbox' => false, 'override' => false],
            ['barrio' => 'Namqom', 'days_ago' => 3, 'hour' => 11, 'diagnosis' => PresumptiveDiagnosis::SOSPECHA_DENGUE, 'priority' => TriagePriority::YELLOW, 'temp' => 39.1, 'outcome' => ConsultationStatus::COMPLETED, 'pending_outbox' => false, 'override' => false],
            ['barrio' => 'Namqom', 'days_ago' => 2, 'hour' => 13, 'diagnosis' => PresumptiveDiagnosis::SINDROME_FEBRIL_INESPECIFICO, 'priority' => TriagePriority::YELLOW, 'temp' => 38.9, 'outcome' => ConsultationStatus::COMPLETED, 'pending_outbox' => false, 'override' => false],
            ['barrio' => 'Namqom', 'days_ago' => 1, 'hour' => 15, 'diagnosis' => PresumptiveDiagnosis::SOSPECHA_DENGUE, 'priority' => TriagePriority::ORANGE, 'temp' => 39.7, 'outcome' => ConsultationStatus::REFERRED_SIPEC, 'pending_outbox' => false, 'override' => true],
            ['barrio' => 'Namqom', 'days_ago' => 0, 'hour' => 11, 'diagnosis' => PresumptiveDiagnosis::SOSPECHA_DENGUE, 'priority' => TriagePriority::YELLOW, 'temp' => 39.1, 'outcome' => ConsultationStatus::COMPLETED, 'pending_outbox' => true, 'override' => false],
            ['barrio' => 'Namqom', 'days_ago' => 2, 'hour' => 17, 'diagnosis' => PresumptiveDiagnosis::GASTROENTERITIS, 'priority' => TriagePriority::GREEN, 'temp' => 37.0, 'outcome' => ConsultationStatus::COMPLETED, 'pending_outbox' => false, 'override' => false],

            // La Nueva Formosa: 4 febriles en 7d + 1 no febril
            ['barrio' => 'La Nueva Formosa', 'days_ago' => 5, 'hour' => 9, 'diagnosis' => PresumptiveDiagnosis::SINDROME_FEBRIL_INESPECIFICO, 'priority' => TriagePriority::YELLOW, 'temp' => 38.7, 'outcome' => ConsultationStatus::COMPLETED, 'pending_outbox' => false, 'override' => false],
            ['barrio' => 'La Nueva Formosa', 'days_ago' => 3, 'hour' => 10, 'diagnosis' => PresumptiveDiagnosis::SOSPECHA_DENGUE, 'priority' => TriagePriority::YELLOW, 'temp' => 39.3, 'outcome' => ConsultationStatus::COMPLETED, 'pending_outbox' => false, 'override' => false],
            ['barrio' => 'La Nueva Formosa', 'days_ago' => 2, 'hour' => 16, 'diagnosis' => PresumptiveDiagnosis::SOSPECHA_DENGUE, 'priority' => TriagePriority::YELLOW, 'temp' => 39.2, 'outcome' => ConsultationStatus::COMPLETED, 'pending_outbox' => false, 'override' => false],
            ['barrio' => 'La Nueva Formosa', 'days_ago' => 1, 'hour' => 10, 'diagnosis' => PresumptiveDiagnosis::IRA, 'priority' => TriagePriority::GREEN, 'temp' => 38.3, 'outcome' => ConsultationStatus::COMPLETED, 'pending_outbox' => false, 'override' => false],
            ['barrio' => 'La Nueva Formosa', 'days_ago' => 4, 'hour' => 17, 'diagnosis' => PresumptiveDiagnosis::TRAUMATISMO_HERIDA, 'priority' => TriagePriority::GREEN, 'temp' => 36.7, 'outcome' => ConsultationStatus::COMPLETED, 'pending_outbox' => false, 'override' => false],

            // San Francisco: 3 febriles en 7d + 1 no febril
            ['barrio' => 'San Francisco', 'days_ago' => 4, 'hour' => 13, 'diagnosis' => PresumptiveDiagnosis::SINDROME_FEBRIL_INESPECIFICO, 'priority' => TriagePriority::YELLOW, 'temp' => 38.8, 'outcome' => ConsultationStatus::COMPLETED, 'pending_outbox' => false, 'override' => false],
            ['barrio' => 'San Francisco', 'days_ago' => 2, 'hour' => 12, 'diagnosis' => PresumptiveDiagnosis::SOSPECHA_DENGUE, 'priority' => TriagePriority::YELLOW, 'temp' => 39.4, 'outcome' => ConsultationStatus::COMPLETED, 'pending_outbox' => false, 'override' => false],
            ['barrio' => 'San Francisco', 'days_ago' => 1, 'hour' => 9, 'diagnosis' => PresumptiveDiagnosis::SOSPECHA_DENGUE, 'priority' => TriagePriority::YELLOW, 'temp' => 39.1, 'outcome' => ConsultationStatus::COMPLETED, 'pending_outbox' => false, 'override' => false],
            ['barrio' => 'San Francisco', 'days_ago' => 3, 'hour' => 16, 'diagnosis' => PresumptiveDiagnosis::OTRO_CLINICO, 'priority' => TriagePriority::BLUE, 'temp' => 36.5, 'outcome' => ConsultationStatus::COMPLETED, 'pending_outbox' => false, 'override' => false],

            // República Argentina (riesgo moderado): 2 febriles en 7d + 1 no febril
            ['barrio' => 'República Argentina', 'days_ago' => 4, 'hour' => 12, 'diagnosis' => PresumptiveDiagnosis::IRA, 'priority' => TriagePriority::GREEN, 'temp' => 38.1, 'outcome' => ConsultationStatus::COMPLETED, 'pending_outbox' => false, 'override' => false],
            ['barrio' => 'República Argentina', 'days_ago' => 1, 'hour' => 14, 'diagnosis' => PresumptiveDiagnosis::SINDROME_FEBRIL_INESPECIFICO, 'priority' => TriagePriority::YELLOW, 'temp' => 38.9, 'outcome' => ConsultationStatus::COMPLETED, 'pending_outbox' => false, 'override' => false],
            ['barrio' => 'República Argentina', 'days_ago' => 2, 'hour' => 11, 'diagnosis' => PresumptiveDiagnosis::HIPERTENSION_CARDIOVASCULAR, 'priority' => TriagePriority::GREEN, 'temp' => 36.6, 'outcome' => ConsultationStatus::COMPLETED, 'pending_outbox' => false, 'override' => false],

            // Guadalupe (riesgo moderado): 1 febril en 7d + 1 no febril
            ['barrio' => 'Guadalupe', 'days_ago' => 3, 'hour' => 15, 'diagnosis' => PresumptiveDiagnosis::SINDROME_FEBRIL_INESPECIFICO, 'priority' => TriagePriority::YELLOW, 'temp' => 38.7, 'outcome' => ConsultationStatus::COMPLETED, 'pending_outbox' => false, 'override' => false],
            ['barrio' => 'Guadalupe', 'days_ago' => 1, 'hour' => 12, 'diagnosis' => PresumptiveDiagnosis::OTRO_CLINICO, 'priority' => TriagePriority::BLUE, 'temp' => 36.4, 'outcome' => ConsultationStatus::COMPLETED, 'pending_outbox' => false, 'override' => false],

            // Centro (riesgo bajo): 0 febriles + 2 controles no febriles
            ['barrio' => 'Centro', 'days_ago' => 3, 'hour' => 10, 'diagnosis' => PresumptiveDiagnosis::HIPERTENSION_CARDIOVASCULAR, 'priority' => TriagePriority::GREEN, 'temp' => 36.5, 'outcome' => ConsultationStatus::COMPLETED, 'pending_outbox' => false, 'override' => false],
            ['barrio' => 'Centro', 'days_ago' => 1, 'hour' => 11, 'diagnosis' => PresumptiveDiagnosis::OTRO_CLINICO, 'priority' => TriagePriority::BLUE, 'temp' => 36.6, 'outcome' => ConsultationStatus::COMPLETED, 'pending_outbox' => false, 'override' => false],
        ];

        $anonymizer = app(AnonymizerService::class);

        foreach ($episodes as $index => $item) {
            $neighborhood = $neighborhoodsByName[$item['barrio']] ?? null;
            if ($neighborhood === null) {
                continue;
            }

            $dni = (string) (90000001 + $index);
            $firstName = self::FICTIONAL_FIRST_NAMES[$index % count(self::FICTIONAL_FIRST_NAMES)];
            $lastName = self::FICTIONAL_LAST_NAMES[intdiv($index, 2) % count(self::FICTIONAL_LAST_NAMES)];
            $birthYear = 1955 + (($index * 7) % 62);
            $gender = ($index % 2 === 0) ? 'femenino' : 'masculino';

            $patient = $this->upsertPatient([
                'dni' => $dni,
                'first_name' => $firstName,
                'last_name' => $lastName,
                'birth_date' => sprintf('%04d-%02d-%02d', $birthYear, ($index % 12) + 1, ($index % 27) + 1),
                'gender' => $gender,
                'phone' => sprintf('3704-50%04d', 1000 + $index),
                'address' => sprintf('Calle Demo Histórica %d', 100 + ($index * 15)),
                'neighborhood_id' => $neighborhood->id,
            ]);

            $episodeMoment = $nowLocal->startOfDay()
                ->subDays($item['days_ago'])
                ->setTime(min($item['hour'], $item['days_ago'] === 0 ? max(0, $nowLocal->hour - 1) : 23), 15);
            if ($episodeMoment->isFuture()) {
                $episodeMoment = $nowLocal->subMinutes(45 + ($index * 3));
            }
            $episodeUtc = $episodeMoment->utc();

            $algorithmicPriority = $item['override'] ? TriagePriority::YELLOW : $item['priority'];
            $symptoms = $this->symptomsForDiagnosis($item['diagnosis'], $index + 1);
            $discriminators = $this->discriminatorsForDiagnosis($item['diagnosis']);

            $triage = Triage::query()->firstOrCreate(
                [
                    'patient_id' => $patient->id,
                    'symptoms' => $symptoms,
                ],
                [
                    'user_id' => ($index % 2 === 0) ? $admission->id : $triageNurse->id,
                    'vital_signs' => [
                        'temperature' => $item['temp'],
                        'systolic_bp' => 118 + ($index % 14),
                        'diastolic_bp' => 74 + ($index % 10),
                        'heart_rate' => $item['temp'] >= 38.5 ? 98 : 76,
                        'respiratory_rate' => $item['temp'] >= 38.5 ? 19 : 16,
                        'spo2' => $item['override'] ? 93 : 98,
                        'discriminators' => $discriminators,
                    ],
                    'algorithmic_priority' => $algorithmicPriority,
                    'final_priority' => $item['priority'],
                    'is_override' => $item['override'],
                    'target_wait_minutes' => $item['priority']->targetWaitMinutes(),
                    'status' => TriageStatus::COMPLETED,
                    'created_at' => $episodeUtc->subMinutes(25),
                    'updated_at' => $episodeUtc,
                ],
            );

            if ($item['override'] && ! TriageAuditLog::query()->where('triage_id', $triage->id)->exists()) {
                TriageAuditLog::query()->create([
                    'triage_id' => $triage->id,
                    'user_id' => $doctor->id,
                    'original_priority' => TriagePriority::YELLOW,
                    'overridden_priority' => TriagePriority::ORANGE,
                    'override_reason' => 'Evolución con dolor abdominal persistente y signos de alarma de dengue; se prioriza atención y derivación SIPEC.',
                    'created_at' => $episodeUtc->subMinutes(18),
                ]);
            }

            $consultation = Consultation::query()->firstOrCreate(
                ['triage_id' => $triage->id],
                [
                    'doctor_id' => $doctor->id,
                    'diagnosis' => $item['diagnosis']->value,
                    'clinical_notes' => $item['outcome'] === ConsultationStatus::REFERRED_SIPEC
                        ? 'Cuadro febril con signos de alarma; estabilizado en CAPS y derivado por SIPEC a hospital de referencia.'
                        : 'Evaluación clínica completa en consultorio CAPS con pautas de alarma y control ambulatorio.',
                    'prescription' => $item['diagnosis']->isFebrile()
                        ? 'Hidratación oral abundante, paracetamol 500 mg cada 8 horas si fiebre; evitar AINEs y aspirina.'
                        : 'Indicaciones higiénico-dietéticas y control programado en CAPS.',
                    'status' => $item['outcome'],
                    'started_at' => $episodeUtc->subMinutes(15),
                    'completed_at' => $episodeUtc,
                    'created_at' => $episodeUtc->subMinutes(15),
                    'updated_at' => $episodeUtc,
                ],
            );

            $outbox = $anonymizer->recordOutboxEvent($consultation, $triage);

            if (! $item['pending_outbox'] && $outbox->status !== OutboxTelemetryStatus::SENT) {
                $outbox->update([
                    'status' => OutboxTelemetryStatus::SENT,
                    'attempts' => 1,
                    'last_error' => null,
                    'sent_at' => $episodeUtc->addSeconds(14),
                ]);
            }
        }
    }

    /**
     * Siembra 5 pacientes activos en sala de espera / llamado para recorrer en vivo
     * las pantallas /triage y /consultas demostrando prioridad MTS sobre FIFO.
     *
     * @param  array<string, Neighborhood>  $neighborhoodsByName
     */
    private function seedActiveEmergencyQueue(
        array $neighborhoodsByName,
        User $admission,
        User $triageNurse,
        CarbonImmutable $nowUtc,
    ): void {
        $activeCases = [
            [
                'dni' => '90000101',
                'first_name' => 'Néstor',
                'last_name' => 'Paredes',
                'birth_date' => '1968-04-12',
                'gender' => 'masculino',
                'phone' => '3704-502101',
                'address' => 'Av. Demo Central 310',
                'barrio' => 'Centro',
                'priority' => TriagePriority::ORANGE,
                'status' => TriageStatus::PENDING_CONSULTATION,
                'minutes_ago' => 8,
                'symptoms' => 'Disnea aguda progresiva y opresión precordial en reposo',
                'vitals' => [
                    'temperature' => 36.7,
                    'systolic_bp' => 152,
                    'diastolic_bp' => 94,
                    'heart_rate' => 114,
                    'respiratory_rate' => 28,
                    'spo2' => 90,
                    'discriminators' => ['acute_dyspnea'],
                    'calculated_discriminator' => 'Disnea aguda o alteración respiratoria severa',
                ],
            ],
            [
                'dni' => '90000102',
                'first_name' => 'Camila',
                'last_name' => 'Alcaraz',
                'birth_date' => '1997-08-23',
                'gender' => 'femenino',
                'phone' => '3704-502102',
                'address' => 'Pasaje Demo Norte 445',
                'barrio' => 'San Miguel',
                'priority' => TriagePriority::YELLOW,
                'status' => TriageStatus::PENDING_CONSULTATION,
                'minutes_ago' => 22,
                'symptoms' => 'Fiebre persistente de 39,4 °C, cefalea retroocular y mialgias hace 48 horas',
                'vitals' => [
                    'temperature' => 39.4,
                    'systolic_bp' => 116,
                    'diastolic_bp' => 74,
                    'heart_rate' => 104,
                    'respiratory_rate' => 18,
                    'spo2' => 97,
                    'discriminators' => ['dengue_suspicion'],
                    'calculated_discriminator' => 'Fiebre persistente > 39°C con sospecha febril de dengue',
                ],
            ],
            [
                'dni' => '90000103',
                'first_name' => 'Diego',
                'last_name' => 'Giménez',
                'birth_date' => '1986-11-05',
                'gender' => 'masculino',
                'phone' => '3704-502103',
                'address' => 'Manzana Demo 18 Casa 9',
                'barrio' => 'Circuito Cinco',
                'priority' => TriagePriority::YELLOW,
                'status' => TriageStatus::CALLED,
                'minutes_ago' => 34,
                'symptoms' => 'Fiebre alta y vómitos persistentes con intolerancia a líquidos',
                'vitals' => [
                    'temperature' => 39.1,
                    'systolic_bp' => 112,
                    'diastolic_bp' => 70,
                    'heart_rate' => 100,
                    'respiratory_rate' => 19,
                    'spo2' => 98,
                    'discriminators' => ['persistent_vomiting'],
                    'calculated_discriminator' => 'Vómitos persistentes o deshidratación moderada',
                ],
            ],
            [
                'dni' => '90000104',
                'first_name' => 'Mónica',
                'last_name' => 'Villalba',
                'birth_date' => '1991-02-19',
                'gender' => 'femenino',
                'phone' => '3704-502104',
                'address' => 'Calle Demo Oeste 712',
                'barrio' => 'Guadalupe',
                'priority' => TriagePriority::GREEN,
                'status' => TriageStatus::PENDING_CONSULTATION,
                'minutes_ago' => 48,
                'symptoms' => 'Febrícula de 37,9 °C, odinofagia y decaimiento general leve',
                'vitals' => [
                    'temperature' => 37.9,
                    'systolic_bp' => 120,
                    'diastolic_bp' => 78,
                    'heart_rate' => 84,
                    'respiratory_rate' => 16,
                    'spo2' => 99,
                    'discriminators' => ['mild_pain'],
                    'calculated_discriminator' => 'Fiebre < 38.5°C sin alteración hemodinámica',
                ],
            ],
            [
                'dni' => '90000105',
                'first_name' => 'Héctor',
                'last_name' => 'Ojeda',
                'birth_date' => '1959-06-30',
                'gender' => 'masculino',
                'phone' => '3704-502105',
                'address' => 'Calle Demo Sur 128',
                'barrio' => 'Centro',
                'priority' => TriagePriority::BLUE,
                'status' => TriageStatus::PENDING_CONSULTATION,
                'minutes_ago' => 62,
                'symptoms' => 'Control periódico de tensión arterial y renovación de receta crónica',
                'vitals' => [
                    'temperature' => 36.4,
                    'systolic_bp' => 126,
                    'diastolic_bp' => 80,
                    'heart_rate' => 72,
                    'respiratory_rate' => 15,
                    'spo2' => 99,
                    'discriminators' => ['routine_check'],
                    'calculated_discriminator' => 'Chequeo de rutina / control periódico',
                ],
            ],
        ];

        foreach ($activeCases as $index => $case) {
            $neighborhood = $neighborhoodsByName[$case['barrio']] ?? null;
            if ($neighborhood === null) {
                continue;
            }

            $patient = $this->upsertPatient([
                'dni' => $case['dni'],
                'first_name' => $case['first_name'],
                'last_name' => $case['last_name'],
                'birth_date' => $case['birth_date'],
                'gender' => $case['gender'],
                'phone' => $case['phone'],
                'address' => $case['address'],
                'neighborhood_id' => $neighborhood->id,
            ]);

            $createdAt = $nowUtc->subMinutes($case['minutes_ago']);

            Triage::query()->firstOrCreate(
                [
                    'patient_id' => $patient->id,
                    'symptoms' => $case['symptoms'],
                ],
                [
                    'user_id' => ($index % 2 === 0) ? $admission->id : $triageNurse->id,
                    'vital_signs' => $case['vitals'],
                    'algorithmic_priority' => $case['priority'],
                    'final_priority' => $case['priority'],
                    'is_override' => false,
                    'target_wait_minutes' => $case['priority']->targetWaitMinutes(),
                    'status' => $case['status'],
                    'created_at' => $createdAt,
                    'updated_at' => $createdAt,
                ],
            );
        }
    }

    /**
     * Siembra una paciente ficticia recurrente (DNI 90100100) sin triage activo
     * para demostrar en vivo la precarga por DNI en /pacientes/nuevo durante la defensa.
     *
     * @param  array<string, Neighborhood>  $neighborhoodsByName
     */
    private function seedRecurringDemoPatient(
        array $neighborhoodsByName,
        User $admission,
        User $doctor,
        CarbonImmutable $nowLocal,
    ): void {
        $sanMiguel = $neighborhoodsByName['San Miguel'] ?? null;
        if ($sanMiguel === null) {
            return;
        }

        $patient = $this->upsertPatient([
            'dni' => '90100100',
            'first_name' => 'Romina',
            'last_name' => 'Cabrera',
            'birth_date' => '1994-07-18',
            'gender' => 'femenino',
            'phone' => '3704-501100',
            'address' => 'Calle Demo Defensa 420',
            'neighborhood_id' => $sanMiguel->id,
        ]);

        $historicalUtc = $nowLocal->startOfDay()->subDays(11)->setTime(10, 30)->utc();

        $triage = Triage::query()->firstOrCreate(
            [
                'patient_id' => $patient->id,
                'symptoms' => 'Control clínico ambulatorio previo sin complicaciones',
            ],
            [
                'user_id' => $admission->id,
                'vital_signs' => [
                    'temperature' => 36.5,
                    'systolic_bp' => 116,
                    'diastolic_bp' => 74,
                    'heart_rate' => 74,
                    'respiratory_rate' => 15,
                    'spo2' => 99,
                    'discriminators' => ['routine_check'],
                ],
                'algorithmic_priority' => TriagePriority::BLUE,
                'final_priority' => TriagePriority::BLUE,
                'is_override' => false,
                'target_wait_minutes' => 240,
                'status' => TriageStatus::COMPLETED,
                'created_at' => $historicalUtc->subMinutes(20),
                'updated_at' => $historicalUtc,
            ],
        );

        $consultation = Consultation::query()->firstOrCreate(
            ['triage_id' => $triage->id],
            [
                'doctor_id' => $doctor->id,
                'diagnosis' => PresumptiveDiagnosis::OTRO_CLINICO->value,
                'clinical_notes' => 'Control ambulatorio de rutina sin hallazgos patológicos.',
                'prescription' => 'Pautas preventivas generales.',
                'status' => ConsultationStatus::COMPLETED,
                'started_at' => $historicalUtc->subMinutes(10),
                'completed_at' => $historicalUtc,
                'created_at' => $historicalUtc->subMinutes(10),
                'updated_at' => $historicalUtc,
            ],
        );

        $outbox = app(AnonymizerService::class)->recordOutboxEvent($consultation, $triage);
        if ($outbox->status !== OutboxTelemetryStatus::SENT) {
            $outbox->update([
                'status' => OutboxTelemetryStatus::SENT,
                'attempts' => 1,
                'last_error' => null,
                'sent_at' => $historicalUtc->addSeconds(10),
            ]);
        }
    }

    /**
     * @param  array{dni: string, first_name: string, last_name: string, birth_date: string, gender: string, phone: string, address: string, neighborhood_id: int}  $attributes
     */
    private function upsertPatient(array $attributes): Patient
    {
        $patient = Patient::withTrashed()->where('dni', $attributes['dni'])->first();

        if ($patient !== null) {
            if ($patient->trashed()) {
                $patient->restore();
            }
            $patient->update($attributes);

            return $patient;
        }

        return Patient::query()->create($attributes);
    }

    private function symptomsForDiagnosis(PresumptiveDiagnosis $diagnosis, int $sequence): string
    {
        return match ($diagnosis) {
            PresumptiveDiagnosis::SOSPECHA_DENGUE => "Episodio demo #{$sequence}: fiebre alta, cefalea retroocular y mialgias compatibles con arbovirosis",
            PresumptiveDiagnosis::SINDROME_FEBRIL_INESPECIFICO => "Episodio demo #{$sequence}: síndrome febril agudo de 48 horas con malestar general",
            PresumptiveDiagnosis::IRA => "Episodio demo #{$sequence}: fiebre moderada, tos seca y congestión respiratoria aguda",
            PresumptiveDiagnosis::GASTROENTERITIS => "Episodio demo #{$sequence}: cuadro gastrointestinal agudo sin deshidratación grave",
            PresumptiveDiagnosis::TRAUMATISMO_HERIDA => "Episodio demo #{$sequence}: traumatismo menor en extremidad sin deformidad",
            PresumptiveDiagnosis::HIPERTENSION_CARDIOVASCULAR => "Episodio demo #{$sequence}: control por elevación tensional ambulatoria",
            PresumptiveDiagnosis::OTRO_CLINICO => "Episodio demo #{$sequence}: consulta clínica ambulatoria de control",
        };
    }

    /**
     * @return list<string>
     */
    private function discriminatorsForDiagnosis(PresumptiveDiagnosis $diagnosis): array
    {
        return match ($diagnosis) {
            PresumptiveDiagnosis::SOSPECHA_DENGUE => ['dengue_suspicion'],
            PresumptiveDiagnosis::SINDROME_FEBRIL_INESPECIFICO => ['moderate_pain'],
            PresumptiveDiagnosis::IRA => ['mild_pain'],
            PresumptiveDiagnosis::GASTROENTERITIS => ['mild_vomiting'],
            PresumptiveDiagnosis::TRAUMATISMO_HERIDA => ['mild_trauma'],
            PresumptiveDiagnosis::HIPERTENSION_CARDIOVASCULAR => ['chronic_stable'],
            PresumptiveDiagnosis::OTRO_CLINICO => ['routine_check'],
        };
    }
}
