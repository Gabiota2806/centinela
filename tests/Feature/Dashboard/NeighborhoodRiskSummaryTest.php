<?php

declare(strict_types=1);

namespace Tests\Feature\Dashboard;

use App\Enums\ConsultationStatus;
use App\Enums\PresumptiveDiagnosis;
use App\Enums\RiskLevel;
use App\Enums\TriageStatus;
use App\Models\Consultation;
use App\Models\EpidemiologySetting;
use App\Models\Neighborhood;
use App\Models\Patient;
use App\Models\Triage;
use App\Services\Epidemiology\NeighborhoodRiskSummary;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * CEN-59: agregados epidemiológicos por barrio para el panel de alertas
 * (docs/specs/geo/spec.md RF-GEO-10; docs/specs/00_contracts.md §2 y §5.1).
 */
class NeighborhoodRiskSummaryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // 28/11/2026 15:00 UTC = 12:00 en Córdoba (UTC-3).
        $this->travelTo(Carbon::parse('2026-11-28 15:00:00', 'UTC'));
    }

    private function summary(): NeighborhoodRiskSummary
    {
        return new NeighborhoodRiskSummary;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function barrio(string $name, string $risk = 'normal', array $attributes = []): Neighborhood
    {
        return Neighborhood::factory()->create(['name' => $name, 'risk_level' => $risk, ...$attributes]);
    }

    private function consulta(
        Neighborhood $barrio,
        string $diagnosis,
        CarbonInterface $completedAt,
        ConsultationStatus $status = ConsultationStatus::COMPLETED,
    ): Consultation {
        $triage = Triage::factory()->create([
            'patient_id' => Patient::factory()->create(['neighborhood_id' => $barrio->id])->id,
            'status' => $status === ConsultationStatus::IN_PROGRESS ? TriageStatus::IN_CONSULTATION : TriageStatus::COMPLETED,
        ]);

        return Consultation::factory()->create([
            'triage_id' => $triage->id,
            'diagnosis' => $diagnosis,
            'status' => $status,
            'started_at' => $completedAt->copy()->subMinutes(20),
            'completed_at' => $status === ConsultationStatus::IN_PROGRESS ? null : $completedAt,
        ]);
    }

    private function clima(string $date, float $rain, float $max = 33.0, float $min = 22.0): void
    {
        DB::table('weather_records')->insert([
            'recorded_date' => $date,
            'temperature_max' => $max,
            'temperature_min' => $min,
            'precipitation_sum' => $rain,
            'relative_humidity_mean' => 78,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_cuenta_casos_febriles_y_consultas_de_los_ultimos_7_dias_por_barrio(): void
    {
        $sanMiguel = $this->barrio('San Miguel');
        $otro = $this->barrio('Villa Hermosa');

        $this->consulta($sanMiguel, 'sospecha_dengue', now()->subDays(1));
        $this->consulta($sanMiguel, 'ira', now()->subDays(6));
        $this->consulta($sanMiguel, 'sindrome_febril_inespecifico', now()->subHours(2), ConsultationStatus::REFERRED_SIPEC);
        $this->consulta($sanMiguel, 'gastroenteritis', now()->subDays(2));
        // Fuera de la ventana o sin cerrar: no cuentan.
        $this->consulta($sanMiguel, 'sospecha_dengue', now()->subDays(8));
        $this->consulta($sanMiguel, 'sospecha_dengue', now()->subHour(), ConsultationStatus::IN_PROGRESS);
        $this->consulta($otro, 'sospecha_dengue', now()->subDay());

        $ranking = $this->summary()->ranking()->keyBy('id');

        $this->assertSame(3, $ranking[$sanMiguel->id]->febrile7d);
        $this->assertSame(4, $ranking[$sanMiguel->id]->total7d);
        $this->assertSame(1, $ranking[$otro->id]->febrile7d);
        $this->assertSame(1, $ranking[$otro->id]->total7d);
    }

    public function test_barrios_sin_consultas_aparecen_con_cero(): void
    {
        $vacio = $this->barrio('Barrio Sin Casos');

        $fila = $this->summary()->ranking()->firstWhere('id', $vacio->id);

        $this->assertSame(0, $fila->febrile7d);
        $this->assertSame(0, $fila->total7d);
        $this->assertSame(RiskLevel::LOW, $fila->level);
    }

    public function test_ordena_por_riesgo_probabilidad_casos_febriles_y_nombre(): void
    {
        $bajoConCasos = $this->barrio('Bajo Con Casos');
        $this->barrio('Moderado A', 'moderate', ['risk_score' => 0.55]);
        $this->barrio('Alto Heredado', 'alto');
        $this->barrio('Alto Fuerte', 'high', ['risk_score' => 0.91]);
        $this->barrio('Bajo Sin Casos', 'normal');
        $this->barrio('Alto Debil', 'high', ['risk_score' => 0.72]);
        $this->consulta($bajoConCasos, 'ira', now()->subDay());

        $nombres = $this->summary()->ranking()->pluck('name')->all();

        $this->assertSame(
            ['Alto Fuerte', 'Alto Debil', 'Alto Heredado', 'Moderado A', 'Bajo Con Casos', 'Bajo Sin Casos'],
            $nombres,
        );
    }

    public function test_tendencia_febril_de_14_dias_en_hora_local(): void
    {
        $barrio = $this->barrio('San Miguel');
        $otro = $this->barrio('Otro');

        $this->consulta($barrio, 'sospecha_dengue', now()->subHour());                       // 28/11 local
        // 28/11 02:00 UTC = 27/11 23:00 en Córdoba: cuenta el día anterior.
        $this->consulta($barrio, 'ira', Carbon::parse('2026-11-28 02:00:00', 'UTC'));
        $this->consulta($barrio, 'gastroenteritis', now()->subHour());                       // no febril
        $this->consulta($otro, 'sospecha_dengue', Carbon::parse('2026-11-20 15:00:00', 'UTC'));

        $tendencia = $this->summary()->febrileTrend();

        $this->assertCount(14, $tendencia);
        $this->assertSame('2026-11-15', $tendencia[0]['date']);
        $this->assertSame('2026-11-28', $tendencia[13]['date']);
        $this->assertSame('28/11', $tendencia[13]['label']);
        $this->assertSame(1, $tendencia[13]['count']);
        $this->assertSame(1, $tendencia[12]['count']);
        $this->assertSame(1, $tendencia[5]['count']);
        $this->assertSame(3, array_sum(array_column($tendencia, 'count')));

        $soloBarrio = $this->summary()->febrileTrend($barrio->id);
        $this->assertSame(2, array_sum(array_column($soloBarrio, 'count')));
    }

    public function test_usa_parametros_por_defecto_si_no_hay_configuracion(): void
    {
        $this->assertSame([
            'rain_threshold_mm' => 40.0,
            'time_lag_days' => 10,
            'febrile_alert_threshold' => 5,
            'high_risk_probability' => 0.7,
        ], $this->summary()->settings());
    }

    public function test_lee_los_parametros_configurados(): void
    {
        DB::table('epidemiology_settings')->insert([
            'rain_threshold_mm' => 25.5,
            'time_lag_days' => 7,
            'febrile_alert_threshold' => 2,
            'high_risk_probability' => 0.65,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertSame([
            'rain_threshold_mm' => 25.5,
            'time_lag_days' => 7,
            'febrile_alert_threshold' => 2,
            'high_risk_probability' => 0.65,
        ], $this->summary()->settings());
    }

    public function test_usa_el_mismo_registro_vigente_que_la_pantalla_de_configuracion_sin_crearlo(): void
    {
        $this->assertSame(0, EpidemiologySetting::count());
        $this->summary()->settings();
        $this->assertSame(0, EpidemiologySetting::count(), 'leer el panel no debe crear la configuración');

        $vigente = EpidemiologySetting::current();
        $vigente->update(['febrile_alert_threshold' => 3]);

        $this->assertSame(3, $this->summary()->settings()['febrile_alert_threshold']);
    }

    public function test_los_diagnosticos_febriles_son_los_del_enum_de_cierre_de_consulta(): void
    {
        $esperados = array_values(array_map(
            fn (PresumptiveDiagnosis $d) => $d->value,
            array_filter(PresumptiveDiagnosis::cases(), fn (PresumptiveDiagnosis $d) => $d->isFebrile()),
        ));

        $this->assertSame($esperados, NeighborhoodRiskSummary::febrileDiagnoses());
        $this->assertContains('sospecha_dengue', NeighborhoodRiskSummary::febrileDiagnoses());
        $this->assertNotContains('gastroenteritis', NeighborhoodRiskSummary::febrileDiagnoses());
    }

    public function test_resumen_climatico_y_lluvia_acumulada_en_la_ventana_de_desfase(): void
    {
        $this->clima('2026-11-28', 12.5);
        $this->clima('2026-11-25', 20);
        $this->clima('2026-11-19', 15);    // dentro de los 10 días de desfase
        $this->clima('2026-11-18', 100);   // fuera de la ventana

        $summary = $this->summary();
        $clima = $summary->weather();

        $this->assertSame(['2026-11-25', '2026-11-28'], $clima->pluck('date')->all());
        $this->assertSame(12.5, $clima->last()['precipitation']);

        $this->assertSame(
            ['total_mm' => 47.5, 'days' => 10, 'threshold_mm' => 40.0, 'exceeded' => true],
            $summary->rainfall(),
        );
    }

    public function test_alertas_por_riesgo_alto_umbral_febril_y_lluvia(): void
    {
        $alto = $this->barrio('San Miguel', 'high', ['risk_score' => 0.84, 'risk_updated_at' => now()->subHour()]);
        $febril = $this->barrio('Villa Hermosa', 'moderate', ['risk_updated_at' => now()->subHour()]);
        foreach (range(1, 5) as $i) {
            $this->consulta($febril, 'sospecha_dengue', now()->subDays($i));
        }
        $this->clima('2026-11-27', 45);

        $alertas = collect($this->summary()->alerts());

        $this->assertSame(['danger', 'warn', 'warn'], $alertas->pluck('type')->all());
        $this->assertStringContainsString('San Miguel', $alertas[0]['message']);
        $this->assertStringContainsString('Villa Hermosa', $alertas[1]['message']);
        $this->assertStringContainsString('5', $alertas[1]['title']);
        $this->assertStringContainsString('45', $alertas[2]['message']);
        $this->assertNotNull($alto);
    }

    public function test_sin_alertas_cuando_todo_esta_bajo_los_umbrales(): void
    {
        $barrio = $this->barrio('San Miguel', 'low', ['risk_updated_at' => now()->subHour()]);
        $this->consulta($barrio, 'sospecha_dengue', now()->subDay());
        $this->clima('2026-11-27', 10);

        $this->assertSame([], $this->summary()->alerts());
    }

    public function test_avisa_si_todavia_no_hay_predicciones_del_hub(): void
    {
        $this->barrio('San Miguel');

        $alertas = $this->summary()->alerts();

        $this->assertCount(1, $alertas);
        $this->assertSame('info', $alertas[0]['type']);
        $this->assertStringContainsString('predicciones', $alertas[0]['title']);
    }

    public function test_recomendaciones_operativas_segun_riesgo_casos_y_lluvia(): void
    {
        $alto = $this->barrio('Alto', 'high');
        $moderado = $this->barrio('Moderado', 'moderate');
        $bajo = $this->barrio('Bajo');
        foreach (range(1, 5) as $i) {
            $this->consulta($bajo, 'ira', now()->subDays($i));
        }

        $summary = $this->summary();
        $recAlto = $summary->recommendations($summary->find($alto->id));
        $recModerado = $summary->recommendations($summary->find($moderado->id));
        $recBajo = $summary->recommendations($summary->find($bajo->id));

        $this->assertStringContainsString('bloqueo de foco', implode(' ', $recAlto));
        $this->assertStringContainsString('descacharrado', implode(' ', $recModerado));
        $this->assertStringContainsString('vigilancia de rutina', implode(' ', $recBajo));
        $this->assertStringContainsString('umbral de 5 casos febriles', implode(' ', $recBajo));
        $this->assertStringNotContainsString('umbral', implode(' ', $recModerado));

        $this->clima('2026-11-27', 60);
        $conLluvia = $this->summary();
        $this->assertStringContainsString('criaderos', implode(' ', $conLluvia->recommendations($conLluvia->find($moderado->id))));
    }

    public function test_find_devuelve_null_para_un_barrio_inexistente(): void
    {
        $this->assertNull($this->summary()->find(999999));
    }

    public function test_la_cantidad_de_consultas_no_crece_con_los_barrios(): void
    {
        $medir = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $summary = $this->summary();
            $summary->ranking();
            $summary->alerts();
            $summary->febrileTrend();
            $summary->weather();
            $count = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $count;
        };

        $barrio = $this->barrio('Uno', 'high');
        $this->consulta($barrio, 'ira', now()->subDay());
        $pocos = $medir();

        foreach (range(1, 30) as $i) {
            $b = $this->barrio("Barrio {$i}", $i % 3 === 0 ? 'high' : 'moderate');
            $this->consulta($b, 'sospecha_dengue', now()->subDays($i % 6 + 1));
        }

        $this->assertSame($pocos, $medir());
    }
}
