<?php

declare(strict_types=1);

namespace Tests\Feature\Dashboard;

use App\Enums\ConsultationStatus;
use App\Enums\TriageStatus;
use App\Livewire\Dashboard\EpidemiologicalAlerts;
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
 * CEN-59: panel de alertas epidemiológicas del dashboard
 * (docs/specs/geo/spec.md RF-GEO-10; docs/specs/00_contracts.md §6).
 */
class EpidemiologicalAlertsTest extends TestCase
{
    use RefreshDatabase;

    private User $director;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-11-28 15:00:00', 'UTC'));
        $this->director = User::factory()->director()->create();
    }

    private function febril(Neighborhood $barrio, int $diasAtras, string $diagnosis = 'sospecha_dengue'): void
    {
        $triage = Triage::factory()->create([
            'patient_id' => Patient::factory()->create(['neighborhood_id' => $barrio->id, 'first_name' => 'Juana', 'last_name' => 'Privada', 'dni' => (string) fake()->unique()->numberBetween(30111222, 30999999)])->id,
            'status' => TriageStatus::COMPLETED,
        ]);

        Consultation::factory()->create([
            'triage_id' => $triage->id,
            'diagnosis' => $diagnosis,
            'status' => ConsultationStatus::COMPLETED,
            'completed_at' => now()->subDays($diasAtras),
        ]);
    }

    /**
     * @return array<string, array{0: string, 1: bool}>
     */
    public static function roles(): array
    {
        return [
            'dirección' => ['director', true],
            'médico' => ['doctor', true],
            'enfermería' => ['triageNurse', true],
            'admisión' => ['admission', false],
        ];
    }

    #[DataProvider('roles')]
    public function test_el_dashboard_integra_el_panel_solo_para_roles_epidemiologicos(string $rol, bool $ve): void
    {
        $respuesta = $this->actingAs(User::factory()->{$rol}()->create())->get('/dashboard')->assertOk();

        $ve ? $respuesta->assertSeeLivewire(EpidemiologicalAlerts::class)->assertSee('Alertas epidemiológicas')
            : $respuesta->assertDontSeeLivewire(EpidemiologicalAlerts::class);
    }

    public function test_admision_no_puede_montar_el_componente(): void
    {
        Livewire::actingAs(User::factory()->admission()->create())
            ->test(EpidemiologicalAlerts::class)
            ->assertForbidden();
    }

    public function test_muestra_banners_metricas_y_ranking_con_apertura_del_detalle(): void
    {
        $alto = Neighborhood::factory()->create(['name' => 'San Miguel', 'risk_level' => 'high', 'risk_score' => 0.8421, 'risk_updated_at' => now()->subHours(3)]);
        $moderado = Neighborhood::factory()->create(['name' => 'Villa Hermosa', 'risk_level' => 'moderate', 'risk_updated_at' => now()->subHours(3)]);
        Neighborhood::factory()->create(['name' => 'Barrio Tranquilo', 'risk_level' => 'normal', 'risk_updated_at' => now()->subHours(3)]);
        foreach (range(1, 5) as $i) {
            $this->febril($moderado, $i);
        }
        $this->febril($alto, 1, 'gastroenteritis');

        Livewire::actingAs($this->director)
            ->test(EpidemiologicalAlerts::class)
            ->assertSee('1 barrio en riesgo alto de brote')
            ->assertSee('Casos febriles sobre el umbral')
            ->assertSee('Villa Hermosa (5)')
            // Métricas: 5 febriles, 6 consultas, 1 barrio alto, última predicción en hora local.
            ->assertSeeHtml('data-metric="febrile">5<')
            ->assertSeeHtml('data-metric="consultations">6<')
            ->assertSeeHtml('data-metric="high">1<')
            ->assertSee('28/11/2026 09:00')
            ->assertSeeInOrder(['San Miguel', 'Villa Hermosa', 'Barrio Tranquilo'])
            ->assertSee('84,2 %')
            ->assertSee('Riesgo Alto')
            ->assertSeeHtml("\$dispatch('open-neighborhood-detail', { neighborhoodId: {$alto->id} })");
    }

    public function test_tendencia_de_14_dias_en_svg_accesible(): void
    {
        $barrio = Neighborhood::factory()->create();
        $this->febril($barrio, 0);
        $this->febril($barrio, 0);
        $this->febril($barrio, 3);

        Livewire::actingAs($this->director)
            ->test(EpidemiologicalAlerts::class)
            ->assertSeeHtml('aria-label="Casos febriles por día, últimos 14 días: 3 en total"')
            ->assertSeeHtml('<title>28/11: 2 casos febriles</title>')
            ->assertSeeHtml('<title>25/11: 1 caso febril</title>')
            ->assertSeeHtml('<title>15/11: 0 casos febriles</title>')
            // El detalle del día se muestra al pasar el mouse o tocar la columna (no depende del tooltip nativo).
            ->assertSeeHtml('x-on:mouseenter="tip = \'28\/11: 2 casos febriles\'"')
            ->assertSeeHtml('x-on:click="tip = \'28\/11: 2 casos febriles\'"')
            ->assertSeeHtml('data-trend-tip');
    }

    public function test_resumen_climatico_y_alerta_de_lluvia(): void
    {
        DB::table('weather_records')->insert([
            ['recorded_date' => '2026-11-27', 'temperature_max' => 34.5, 'temperature_min' => 23.1, 'precipitation_sum' => 48.2, 'relative_humidity_mean' => 81, 'created_at' => now(), 'updated_at' => now()],
            ['recorded_date' => '2026-11-28', 'temperature_max' => 31.0, 'temperature_min' => 22.0, 'precipitation_sum' => 0, 'relative_humidity_mean' => 70, 'created_at' => now(), 'updated_at' => now()],
        ]);

        Livewire::actingAs($this->director)
            ->test(EpidemiologicalAlerts::class)
            ->assertSee('Lluvias por encima del umbral')
            ->assertSee('48,2 mm')
            ->assertSee('34,5°')
            ->assertSee('Acumulado 10 días');
    }

    public function test_estado_vacio_sin_barrios_ni_clima(): void
    {
        Livewire::actingAs($this->director)
            ->test(EpidemiologicalAlerts::class)
            ->assertSee('No hay barrios cargados')
            ->assertSee('Sin registros climáticos')
            ->assertSee('Sin sincronizar');
    }

    public function test_no_expone_datos_personales_ni_emojis(): void
    {
        $barrio = Neighborhood::factory()->create(['risk_level' => 'high']);
        $this->febril($barrio, 1);

        $html = Livewire::actingAs($this->director)->test(EpidemiologicalAlerts::class)->html();

        $this->assertStringNotContainsString('Juana', $html);
        $this->assertStringNotContainsString('Privada', $html);
        $this->assertStringNotContainsString(Patient::first()->dni, $html);
        $this->assertDoesNotMatchRegularExpression('/[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}]/u', $html);
    }
}
