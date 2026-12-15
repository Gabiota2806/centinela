<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\ConsultationStatus;
use App\Enums\OutboxTelemetryStatus;
use App\Enums\PresumptiveDiagnosis;
use App\Enums\TriagePriority;
use App\Enums\TriageStatus;
use App\Models\Consultation;
use App\Models\Neighborhood;
use App\Models\OutboxTelemetryEvent;
use App\Models\Patient;
use App\Models\Triage;
use App\Models\User;
use App\Services\Telemetry\AnonymizerService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Extiende DemoScenarioSeeder a una ventana de 28 días (4 EpiWeeks) con fechas vigentes
 * a la fecha de ejecución y sincroniza la telemetría real hacia el Hub FastAPI para
 * ejecutar el análisis Random Forest en vivo.
 */
class LiveAnalyticsDemoSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(DemoScenarioSeeder::class);

        $tz = (string) config('centinela.timezone', 'America/Argentina/Cordoba');
        $nowLocal = CarbonImmutable::now($tz);

        $admission = User::query()->where('email', 'admision@centinela.local')->firstOrFail();
        $triageNurse = User::query()->where('email', 'triage@centinela.local')->firstOrFail();
        $doctor = User::query()->where('email', 'medico@centinela.local')->firstOrFail();

        $neighborhoodsByName = Neighborhood::query()
            ->whereIn('name', [
                'San Miguel',
                'Circuito Cinco',
                'Namqom',
                'La Nueva Formosa',
                'República Argentina',
                'Guadalupe',
            ])
            ->get()
            ->keyBy('name');

        $this->seedExtendedFourWeekHistory($neighborhoodsByName->all(), $admission, $triageNurse, $doctor, $nowLocal);
        $this->pushTelemetryToHub();
        $this->syncRiskFromHub();
    }

    /**
     * Siembra episodios adicionales entre 14 y 26 días atrás para completar 4 semanas epidemiológicas
     * reales (necesarias para los retardos lag_7d y lag_14d del Random Forest).
     *
     * @param  array<string, Neighborhood>  $neighborhoodsByName
     */
    private function seedExtendedFourWeekHistory(
        array $neighborhoodsByName,
        User $admission,
        User $triageNurse,
        User $doctor,
        CarbonImmutable $nowLocal,
    ): void {
        $episodes = [
            // Semana -3 (21..26 días atrás)
            ['barrio' => 'San Miguel', 'days_ago' => 25, 'hour' => 10, 'diagnosis' => PresumptiveDiagnosis::SINDROME_FEBRIL_INESPECIFICO, 'priority' => TriagePriority::YELLOW, 'temp' => 38.6],
            ['barrio' => 'San Miguel', 'days_ago' => 23, 'hour' => 14, 'diagnosis' => PresumptiveDiagnosis::SOSPECHA_DENGUE, 'priority' => TriagePriority::YELLOW, 'temp' => 39.0],
            ['barrio' => 'Circuito Cinco', 'days_ago' => 24, 'hour' => 11, 'diagnosis' => PresumptiveDiagnosis::SINDROME_FEBRIL_INESPECIFICO, 'priority' => TriagePriority::YELLOW, 'temp' => 38.5],
            ['barrio' => 'Namqom', 'days_ago' => 22, 'hour' => 15, 'diagnosis' => PresumptiveDiagnosis::IRA, 'priority' => TriagePriority::GREEN, 'temp' => 38.1],
            ['barrio' => 'República Argentina', 'days_ago' => 24, 'hour' => 9, 'diagnosis' => PresumptiveDiagnosis::GASTROENTERITIS, 'priority' => TriagePriority::GREEN, 'temp' => 36.9],

            // Semana -2 (14..20 días atrás)
            ['barrio' => 'San Miguel', 'days_ago' => 19, 'hour' => 9, 'diagnosis' => PresumptiveDiagnosis::SOSPECHA_DENGUE, 'priority' => TriagePriority::YELLOW, 'temp' => 39.2],
            ['barrio' => 'San Miguel', 'days_ago' => 17, 'hour' => 12, 'diagnosis' => PresumptiveDiagnosis::SINDROME_FEBRIL_INESPECIFICO, 'priority' => TriagePriority::YELLOW, 'temp' => 38.8],
            ['barrio' => 'San Miguel', 'days_ago' => 15, 'hour' => 16, 'diagnosis' => PresumptiveDiagnosis::SOSPECHA_DENGUE, 'priority' => TriagePriority::ORANGE, 'temp' => 39.6],
            ['barrio' => 'Circuito Cinco', 'days_ago' => 18, 'hour' => 10, 'diagnosis' => PresumptiveDiagnosis::SOSPECHA_DENGUE, 'priority' => TriagePriority::YELLOW, 'temp' => 39.1],
            ['barrio' => 'Circuito Cinco', 'days_ago' => 16, 'hour' => 14, 'diagnosis' => PresumptiveDiagnosis::SINDROME_FEBRIL_INESPECIFICO, 'priority' => TriagePriority::YELLOW, 'temp' => 38.7],
            ['barrio' => 'Namqom', 'days_ago' => 17, 'hour' => 11, 'diagnosis' => PresumptiveDiagnosis::SOSPECHA_DENGUE, 'priority' => TriagePriority::YELLOW, 'temp' => 39.0],
            ['barrio' => 'La Nueva Formosa', 'days_ago' => 16, 'hour' => 13, 'diagnosis' => PresumptiveDiagnosis::SINDROME_FEBRIL_INESPECIFICO, 'priority' => TriagePriority::YELLOW, 'temp' => 38.7],
            ['barrio' => 'República Argentina', 'days_ago' => 18, 'hour' => 15, 'diagnosis' => PresumptiveDiagnosis::SINDROME_FEBRIL_INESPECIFICO, 'priority' => TriagePriority::YELLOW, 'temp' => 38.4],
            ['barrio' => 'Guadalupe', 'days_ago' => 15, 'hour' => 10, 'diagnosis' => PresumptiveDiagnosis::IRA, 'priority' => TriagePriority::GREEN, 'temp' => 38.0],
        ];

        $anonymizer = app(AnonymizerService::class);

        foreach ($episodes as $index => $episode) {
            $neighborhood = $neighborhoodsByName[$episode['barrio']] ?? null;
            if ($neighborhood === null) {
                continue;
            }

            $sequence = $index + 1;
            $dni = sprintf('90200%03d', $sequence);
            $patient = Patient::query()->updateOrCreate(
                ['dni' => $dni],
                [
                    'first_name' => 'Paciente',
                    'last_name' => sprintf('Histórico %02d', $sequence),
                    'birth_date' => '1991-05-12',
                    'gender' => $sequence % 2 === 0 ? 'femenino' : 'masculino',
                    'phone' => sprintf('3704-600%03d', $sequence),
                    'address' => sprintf('Mz %d Casa %d - %s', ($sequence % 12) + 1, $sequence, $episode['barrio']),
                    'neighborhood_id' => $neighborhood->id,
                ],
            );

            $completedLocal = $nowLocal->startOfDay()->subDays($episode['days_ago'])->setTime($episode['hour'], 15);
            $completedUtc = $completedLocal->utc();
            $symptoms = sprintf('Episodio histórico extendido #%d (%s)', $sequence, $episode['diagnosis']->value);

            $triage = Triage::query()->firstOrCreate(
                ['patient_id' => $patient->id, 'symptoms' => $symptoms],
                [
                    'user_id' => $triageNurse->id,
                    'vital_signs' => [
                        'temperature' => $episode['temp'],
                        'systolic_bp' => 118,
                        'diastolic_bp' => 76,
                        'heart_rate' => 86,
                        'respiratory_rate' => 18,
                        'spo2' => 98,
                        'discriminators' => [],
                    ],
                    'algorithmic_priority' => $episode['priority'],
                    'final_priority' => $episode['priority'],
                    'is_override' => false,
                    'target_wait_minutes' => 60,
                    'status' => TriageStatus::COMPLETED,
                    'created_at' => $completedUtc->subMinutes(25),
                    'updated_at' => $completedUtc,
                ],
            );

            $consultation = Consultation::query()->firstOrCreate(
                ['triage_id' => $triage->id],
                [
                    'doctor_id' => $doctor->id,
                    'diagnosis' => $episode['diagnosis']->value,
                    'clinical_notes' => 'Registro histórico extendido para evaluación temporal de 4 EpiWeeks.',
                    'prescription' => 'Control clínico ambulatorio e hidratación.',
                    'status' => ConsultationStatus::COMPLETED,
                    'started_at' => $completedUtc->subMinutes(15),
                    'completed_at' => $completedUtc,
                    'created_at' => $completedUtc->subMinutes(15),
                    'updated_at' => $completedUtc,
                ],
            );

            $anonymizer->recordOutboxEvent($consultation, $triage);
        }
    }

    private function pushTelemetryToHub(): void
    {
        $hubUrl = rtrim((string) (config('centinela.hub.url') ?: config('analytics.hub_url', '')), '/');
        $capsKey = (string) (config('centinela.hub.api_key') ?: config('analytics.api_key', ''));

        if ($hubUrl === '' || $capsKey === '') {
            return;
        }

        $events = OutboxTelemetryEvent::query()->orderBy('id')->get();
        foreach ($events as $event) {
            try {
                $response = Http::acceptJson()
                    ->timeout(5)
                    ->withHeaders(['X-CAPS-Key' => $capsKey])
                    ->post("{$hubUrl}/api/v1/telemetry", $event->payload);

                if ($response->successful() && $event->status !== OutboxTelemetryStatus::SENT) {
                    $event->update([
                        'status' => OutboxTelemetryStatus::SENT,
                        'attempts' => $event->attempts + 1,
                        'last_error' => null,
                        'sent_at' => now(),
                    ]);
                }
            } catch (Throwable) {
                // Tolerante a ejecución sin el Hub levantado (ej. tests unitarios aislados).
                break;
            }
        }
    }

    private function syncRiskFromHub(): void
    {
        try {
            Artisan::call('epidemiology:sync-risk');
        } catch (Throwable) {
            // Conserva los niveles locales si el Hub no está accesible en este entorno.
        }
    }
}
