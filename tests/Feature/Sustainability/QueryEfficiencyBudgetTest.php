<?php

declare(strict_types=1);

namespace Tests\Feature\Sustainability;

use App\Enums\TriagePriority;
use App\Enums\TriageStatus;
use App\Livewire\Admin\EpidemiologySettings;
use App\Livewire\Doctor\MedicalQueue;
use App\Livewire\Patients\PatientDirectory;
use App\Livewire\Triage\EvaluatePatient;
use App\Models\Neighborhood;
use App\Models\Patient;
use App\Models\Triage;
use App\Models\User;
use App\Models\WeatherRecord;
use App\Services\Weather\OpenMeteoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class QueryEfficiencyBudgetTest extends TestCase
{
    use RefreshDatabase;

    public function test_cola_medica_escala_en_o1_sin_consultas_n_mas_1(): void
    {
        $doctor = User::factory()->doctor()->create();
        $nurse = User::factory()->triageNurse()->create();
        $neighborhood = Neighborhood::factory()->create();

        $this->seedActiveTriages(3, $nurse, $neighborhood);
        $queriesWith3 = $this->countQueries(function () use ($doctor): void {
            Livewire::actingAs($doctor)->test(MedicalQueue::class);
        });

        $this->seedActiveTriages(12, $nurse, $neighborhood);
        $queriesWith15 = $this->countQueries(function () use ($doctor): void {
            Livewire::actingAs($doctor)->test(MedicalQueue::class);
        });

        $this->assertSame(
            $queriesWith3,
            $queriesWith15,
            "MedicalQueue no debe incrementar queries al escalar de 3 a 15 triages (3={$queriesWith3}, 15={$queriesWith15}).",
        );
        $this->assertLessThanOrEqual(8, $queriesWith15);
    }

    public function test_padron_de_pacientes_escala_en_o1_sin_consultas_n_mas_1(): void
    {
        $admission = User::factory()->admission()->create();
        $nurse = User::factory()->triageNurse()->create();
        $neighborhood = Neighborhood::factory()->create();

        $this->seedActiveTriages(3, $nurse, $neighborhood);
        $queriesWith3 = $this->countQueries(function () use ($admission): void {
            Livewire::actingAs($admission)->test(PatientDirectory::class);
        });

        $this->seedActiveTriages(9, $nurse, $neighborhood);
        $queriesWith12 = $this->countQueries(function () use ($admission): void {
            Livewire::actingAs($admission)->test(PatientDirectory::class);
        });

        $this->assertSame(
            $queriesWith3,
            $queriesWith12,
            "PatientDirectory no debe incrementar queries al escalar de 3 a 12 pacientes (3={$queriesWith3}, 12={$queriesWith12}).",
        );
        $this->assertLessThanOrEqual(6, $queriesWith12);
    }

    public function test_panel_de_triage_y_posiciones_de_cola_escalan_en_o1_sin_n_mas_1(): void
    {
        $nurse = User::factory()->triageNurse()->create();
        $neighborhood = Neighborhood::factory()->create();

        $this->seedActiveTriages(3, $nurse, $neighborhood);
        $queriesWith3 = $this->countQueries(function () use ($nurse): void {
            Livewire::actingAs($nurse)->test(EvaluatePatient::class);
        });

        $this->seedActiveTriages(9, $nurse, $neighborhood);
        $queriesWith12 = $this->countQueries(function () use ($nurse): void {
            Livewire::actingAs($nurse)->test(EvaluatePatient::class);
        });

        $this->assertSame(
            $queriesWith3,
            $queriesWith12,
            "EvaluatePatient no debe incrementar queries al escalar de 3 a 12 triages pendientes (3={$queriesWith3}, 12={$queriesWith12}).",
        );
        $this->assertLessThanOrEqual(10, $queriesWith12);
    }

    public function test_cache_climatica_de_contingencia_evita_consultas_sql_repetitivas(): void
    {
        $director = User::factory()->director()->create();

        for ($day = 0; $day < 7; $day++) {
            WeatherRecord::factory()->create([
                'recorded_date' => now()->subDays($day)->toDateString(),
            ]);
        }

        /** @var OpenMeteoService $service */
        $service = app(OpenMeteoService::class);
        $service->refreshContingencyCache();

        $queriesOnCacheHit = $this->countQueries(function () use ($service): void {
            $records = $service->getContingencyWeather();
            $this->assertCount(7, $records);
        });

        $this->assertSame(0, $queriesOnCacheHit, 'La lectura de contingencia climática con caché caliente debe ejecutar 0 queries SQL.');

        $settingsQueries = $this->countQueries(function () use ($director): void {
            Livewire::actingAs($director)->test(EpidemiologySettings::class);
        });

        $this->assertLessThanOrEqual(8, $settingsQueries);
    }

    public function test_indices_criticos_de_eficiencia_y_postgis_existen_en_esquema(): void
    {
        $indexes = collect(DB::select(
            "SELECT tablename, indexname, indexdef FROM pg_indexes WHERE schemaname = 'centinela'"
        ))->keyBy('indexname');

        $expected = [
            'idx_triages_active_queue',
            'neighborhoods_geometry_spatialindex',
            'idx_outbox_pending_queue',
            'patients_dni_unique',
            'weather_records_recorded_date_unique',
        ];

        foreach ($expected as $indexName) {
            $this->assertTrue(
                $indexes->has($indexName),
                "Falta el índice crítico de eficiencia {$indexName} en el esquema centinela.",
            );
        }

        $this->assertStringContainsString(
            'using gist',
            strtolower((string) $indexes->get('neighborhoods_geometry_spatialindex')->indexdef),
        );
    }

    private function seedActiveTriages(int $count, User $nurse, Neighborhood $neighborhood): void
    {
        $priorities = [
            TriagePriority::RED,
            TriagePriority::ORANGE,
            TriagePriority::YELLOW,
            TriagePriority::GREEN,
            TriagePriority::BLUE,
        ];

        for ($i = 0; $i < $count; $i++) {
            $patient = Patient::factory()->create([
                'neighborhood_id' => $neighborhood->id,
            ]);

            Triage::factory()->create([
                'patient_id' => $patient->id,
                'user_id' => $nurse->id,
                'algorithmic_priority' => $priorities[$i % count($priorities)],
                'final_priority' => $priorities[$i % count($priorities)],
                'status' => TriageStatus::PENDING_CONSULTATION,
            ]);
        }
    }

    private function countQueries(callable $callback): int
    {
        $count = 0;
        DB::listen(static function () use (&$count): void {
            $count++;
        });

        $callback();

        DB::flushQueryLog();
        DB::getEventDispatcher()?->forget('Illuminate\Database\Events\QueryExecuted');

        return $count;
    }
}
