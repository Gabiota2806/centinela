<?php

declare(strict_types=1);

namespace Tests\Feature\Map;

use App\Enums\ConsultationStatus;
use App\Enums\TriageStatus;
use App\Livewire\Map\NeighborhoodDetailModal;
use App\Models\Consultation;
use App\Models\Neighborhood;
use App\Models\Patient;
use App\Models\Triage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * CEN-64: ventana informativa del barrio al hacer clic en el mapa o en el
 * ranking (docs/specs/geo/spec.md RF-GEO-12; docs/specs/00_contracts.md §6).
 */
class NeighborhoodDetailModalTest extends TestCase
{
    use RefreshDatabase;

    private User $director;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-11-28 15:00:00', 'UTC'));
        $this->director = User::factory()->director()->create();
    }

    private function consulta(Neighborhood $barrio, string $diagnosis, int $diasAtras): void
    {
        $triage = Triage::factory()->create([
            'patient_id' => Patient::factory()->create([
                'neighborhood_id' => $barrio->id,
                'first_name' => 'Juana',
                'last_name' => 'Privada',
                'dni' => (string) fake()->unique()->numberBetween(30111222, 30999999),
            ])->id,
            'status' => TriageStatus::COMPLETED,
        ]);

        Consultation::factory()->create([
            'triage_id' => $triage->id,
            'diagnosis' => $diagnosis,
            'status' => ConsultationStatus::COMPLETED,
            'completed_at' => now()->subDays($diasAtras),
        ]);
    }

    public function test_esta_cerrado_hasta_recibir_el_evento(): void
    {
        Livewire::actingAs($this->director)
            ->test(NeighborhoodDetailModal::class)
            ->assertSet('show', false)
            ->assertDontSeeHtml('role="dialog"');
    }

    public function test_abre_con_el_detalle_del_barrio_al_recibir_open_neighborhood_detail(): void
    {
        $barrio = Neighborhood::factory()->create([
            'name' => 'San Miguel',
            'risk_level' => 'high',
            'risk_score' => 0.8421,
            'risk_updated_at' => Carbon::parse('2026-11-28 12:00:00', 'UTC'),
        ]);
        foreach ([1, 2, 3] as $dias) {
            $this->consulta($barrio, 'sospecha_dengue', $dias);
        }
        $this->consulta($barrio, 'traumatismo_herida', 1);
        DB::table('weather_records')->insert([
            'recorded_date' => '2026-11-27', 'temperature_max' => 35.4, 'temperature_min' => 24.0,
            'precipitation_sum' => 18.6, 'relative_humidity_mean' => 80, 'created_at' => now(), 'updated_at' => now(),
        ]);

        Livewire::actingAs($this->director)
            ->test(NeighborhoodDetailModal::class)
            ->dispatch('open-neighborhood-detail', neighborhoodId: $barrio->id)
            ->assertSet('show', true)
            ->assertSeeHtml('role="dialog"')
            ->assertSee('San Miguel')
            ->assertSee('Riesgo Alto')
            ->assertSee('84,2 %')
            ->assertSee('28/11/2026 09:00')
            ->assertSeeHtml('data-detail="febrile">3<')
            ->assertSeeHtml('data-detail="consultations">4<')
            ->assertSee('Casos febriles por día, últimos 14 días: 3 en total', false)
            ->assertSee('18,6 mm')
            ->assertSee('35,4°')
            ->assertSee('bloqueo de foco');
    }

    /**
     * @return array<string, array{0: string, 1: int, 2: float, 3: list<string>, 4: list<string>}>
     */
    public static function escenarios(): array
    {
        return [
            'riesgo moderado sin umbral ni lluvia' => ['moderate', 1, 0, ['descacharrado'], ['Superó el umbral', 'criaderos', 'bloqueo de foco']],
            'riesgo bajo con umbral febril superado' => ['normal', 5, 0, ['vigilancia de rutina', 'umbral de 5 casos febriles'], ['bloqueo de foco']],
            'riesgo bajo con lluvia sobre el umbral' => ['low', 0, 55, ['criaderos'], ['umbral de 5']],
        ];
    }

    /**
     * @param  list<string>  $ve
     * @param  list<string>  $noVe
     */
    #[DataProvider('escenarios')]
    public function test_recomendaciones_operativas_segun_el_escenario(string $riesgo, int $febriles, float $lluvia, array $ve, array $noVe): void
    {
        $barrio = Neighborhood::factory()->create(['risk_level' => $riesgo]);
        foreach (range(1, max(1, $febriles)) as $i) {
            $febriles > 0 && $this->consulta($barrio, 'ira', $i);
        }
        if ($lluvia > 0) {
            DB::table('weather_records')->insert([
                'recorded_date' => '2026-11-26', 'precipitation_sum' => $lluvia, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $modal = Livewire::actingAs($this->director)
            ->test(NeighborhoodDetailModal::class)
            ->dispatch('open-neighborhood-detail', neighborhoodId: $barrio->id);

        foreach ($ve as $texto) {
            $modal->assertSee($texto);
        }
        foreach ($noVe as $texto) {
            $modal->assertDontSee($texto);
        }
    }

    public function test_se_cierra_y_limpia_el_barrio(): void
    {
        $barrio = Neighborhood::factory()->create(['name' => 'San Miguel']);

        Livewire::actingAs($this->director)
            ->test(NeighborhoodDetailModal::class)
            ->dispatch('open-neighborhood-detail', neighborhoodId: $barrio->id)
            ->call('close')
            ->assertSet('show', false)
            ->assertSet('neighborhoodId', null)
            ->assertDontSee('San Miguel');
    }

    public function test_cierra_con_escape_o_clic_fuera(): void
    {
        $barrio = Neighborhood::factory()->create();

        Livewire::actingAs($this->director)
            ->test(NeighborhoodDetailModal::class)
            ->dispatch('open-neighborhood-detail', neighborhoodId: $barrio->id)
            ->assertSeeHtml('x-on:keydown.escape.window="$wire.close()"')
            ->assertSeeHtml('x-on:click.self="$wire.close()"');
    }

    public function test_barrio_inexistente_muestra_un_aviso(): void
    {
        Livewire::actingAs($this->director)
            ->test(NeighborhoodDetailModal::class)
            ->dispatch('open-neighborhood-detail', neighborhoodId: 999999)
            ->assertSet('show', true)
            ->assertSee('El barrio seleccionado ya no está disponible');
    }

    public function test_admision_no_puede_abrir_el_detalle(): void
    {
        Livewire::actingAs(User::factory()->admission()->create())
            ->test(NeighborhoodDetailModal::class)
            ->assertForbidden();
    }

    public function test_cada_apertura_vuelve_a_verificar_el_permiso(): void
    {
        $barrio = Neighborhood::factory()->create();
        $modal = Livewire::actingAs($this->director)->test(NeighborhoodDetailModal::class);

        $this->actingAs(User::factory()->admission()->create());

        $modal->dispatch('open-neighborhood-detail', neighborhoodId: $barrio->id)->assertForbidden();
    }

    public function test_el_dashboard_monta_el_modal_para_roles_epidemiologicos(): void
    {
        $this->actingAs($this->director)->get('/dashboard')->assertSeeLivewire(NeighborhoodDetailModal::class);
        $this->actingAs(User::factory()->admission()->create())->get('/dashboard')->assertDontSeeLivewire(NeighborhoodDetailModal::class);
    }

    public function test_no_expone_datos_personales_ni_emojis(): void
    {
        $barrio = Neighborhood::factory()->create(['risk_level' => 'high']);
        $this->consulta($barrio, 'sospecha_dengue', 1);

        $html = Livewire::actingAs($this->director)
            ->test(NeighborhoodDetailModal::class)
            ->dispatch('open-neighborhood-detail', neighborhoodId: $barrio->id)
            ->html();

        $this->assertStringNotContainsString('Juana', $html);
        $this->assertStringNotContainsString('Privada', $html);
        $this->assertStringNotContainsString(Patient::first()->dni, $html);
        $this->assertDoesNotMatchRegularExpression('/[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}]/u', $html);
    }
}
