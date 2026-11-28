<?php

declare(strict_types=1);

namespace Tests\Feature\Dashboard;

use App\Enums\ConsultationStatus;
use App\Enums\TriageStatus;
use App\Models\Consultation;
use App\Models\Neighborhood;
use App\Models\Patient;
use App\Models\Triage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * CEN-65: el dashboard epidemiológico escala a los 105 barrios de Formosa
 * Capital sin consultas N+1 (docs/specs/geo/spec.md RF-GEO-11 y RF-GEO-12).
 */
class DashboardPerformanceTest extends TestCase
{
    use RefreshDatabase;

    private function barrios(int $cantidad): void
    {
        foreach (range(1, $cantidad) as $i) {
            $barrio = Neighborhood::factory()->create([
                'name' => "Barrio {$i}",
                'risk_level' => ['low', 'moderate', 'high'][$i % 3],
                'risk_score' => ($i % 100) / 100,
                'risk_updated_at' => now(),
            ]);

            $triage = Triage::factory()->create([
                'patient_id' => Patient::factory()->create(['neighborhood_id' => $barrio->id])->id,
                'status' => TriageStatus::COMPLETED,
            ]);
            Consultation::factory()->create([
                'triage_id' => $triage->id,
                'diagnosis' => $i % 2 ? 'sospecha_dengue' : 'gastroenteritis',
                'status' => ConsultationStatus::COMPLETED,
                'completed_at' => now()->subDays($i % 6),
            ]);
        }
    }

    /**
     * @return array{queries: int, ms: float}
     */
    private function medirDashboard(User $usuario): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $inicio = hrtime(true);

        $this->actingAs($usuario)->get('/dashboard')->assertOk();

        $ms = (hrtime(true) - $inicio) / 1e6;
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        return ['queries' => $queries, 'ms' => $ms];
    }

    public function test_el_dashboard_con_105_barrios_no_hace_consultas_por_barrio(): void
    {
        $director = User::factory()->director()->create();

        $this->barrios(3);
        $this->medirDashboard($director); // calentamiento de vistas compiladas
        $pocos = $this->medirDashboard($director);

        $this->barrios(102);
        $muchos = $this->medirDashboard($director);

        $this->assertSame(105, Neighborhood::count());
        $this->assertSame($pocos['queries'], $muchos['queries']);
        $this->assertLessThan(20, $muchos['queries']);
        // Presupuesto holgado para el CI: el render real ronda las decenas de ms.
        $this->assertLessThan(1500, $muchos['ms'], "Dashboard con 105 barrios en {$muchos['ms']} ms");
    }
}
