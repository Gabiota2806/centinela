<?php

declare(strict_types=1);

namespace Tests\Feature\Seeders;

use App\Enums\OutboxTelemetryStatus;
use App\Enums\TriageStatus;
use App\Models\Consultation;
use App\Models\EpidemiologySetting;
use App\Models\Neighborhood;
use App\Models\OutboxTelemetryEvent;
use App\Models\Patient;
use App\Models\Triage;
use App\Models\TriageAuditLog;
use App\Models\User;
use App\Models\WeatherRecord;
use App\Services\Weather\OpenMeteoService;
use Database\Seeders\DemoScenarioSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * CEN-68: verifica idempotencia, riqueza epidemiológica offline y cumplimiento
 * Ley N° 25.326 del escenario de demostración para defensa (DemoScenarioSeeder).
 */
class DemoScenarioSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_scenario_seeder_es_idempotente_y_prepara_el_entorno_offline_completo(): void
    {
        Cache::flush();

        $this->seed(DemoScenarioSeeder::class);

        $firstCounts = [
            'users' => User::query()->count(),
            'neighborhoods' => Neighborhood::query()->count(),
            'patients' => Patient::query()->count(),
            'triages' => Triage::query()->count(),
            'consultations' => Consultation::query()->count(),
            'audit_logs' => TriageAuditLog::query()->count(),
            'weather' => WeatherRecord::query()->count(),
            'settings' => EpidemiologySetting::query()->count(),
            'outbox' => OutboxTelemetryEvent::query()->count(),
        ];

        // Segunda corrida: idempotencia estricta sin duplicados.
        $this->seed(DemoScenarioSeeder::class);

        $this->assertSame(4, $firstCounts['users']);
        $this->assertSame(113, $firstCounts['neighborhoods']);
        $this->assertSame(14, $firstCounts['weather']);
        $this->assertSame(1, $firstCounts['settings']);
        $this->assertSame(50, $firstCounts['patients']);
        $this->assertSame(50, $firstCounts['triages']);
        $this->assertSame(45, $firstCounts['consultations']);
        $this->assertSame(1, $firstCounts['audit_logs']);
        $this->assertSame(45, $firstCounts['outbox']);

        $this->assertSame($firstCounts['users'], User::query()->count());
        $this->assertSame($firstCounts['neighborhoods'], Neighborhood::query()->count());
        $this->assertSame($firstCounts['patients'], Patient::query()->count());
        $this->assertSame($firstCounts['triages'], Triage::query()->count());
        $this->assertSame($firstCounts['consultations'], Consultation::query()->count());
        $this->assertSame($firstCounts['audit_logs'], TriageAuditLog::query()->count());
        $this->assertSame($firstCounts['weather'], WeatherRecord::query()->count());
        $this->assertSame($firstCounts['settings'], EpidemiologySetting::query()->count());
        $this->assertSame($firstCounts['outbox'], OutboxTelemetryEvent::query()->count());

        // Estratificación realista en 3 clases y fecha de predicción poblada en los 113 barrios.
        $this->assertSame(8, Neighborhood::query()->where('risk_level', 'high')->count());
        $this->assertSame(12, Neighborhood::query()->where('risk_level', 'moderate')->count());
        $this->assertSame(93, Neighborhood::query()->where('risk_level', 'low')->count());
        $this->assertSame(0, Neighborhood::query()->whereNull('risk_updated_at')->count());

        // Caché climática de contingencia precalentada para defensa 100% offline.
        $cachedWeather = Cache::get(OpenMeteoService::CONTINGENCY_CACHE_KEY, []);
        $this->assertCount(7, $cachedWeather);

        // Sala de guardia activa multi-prioridad + paciente recurrente sin triage activo (DNI 90100100).
        $this->assertSame(4, Triage::query()->where('status', TriageStatus::PENDING_CONSULTATION)->count());
        $this->assertSame(1, Triage::query()->where('status', TriageStatus::CALLED)->count());

        $recurring = Patient::query()->where('dni', '90100100')->firstOrFail();
        $this->assertSame('Romina', $recurring->first_name);
        $this->assertFalse(
            Triage::query()
                ->where('patient_id', $recurring->id)
                ->whereIn('status', [
                    TriageStatus::PENDING_CONSULTATION->value,
                    TriageStatus::CALLED->value,
                    TriageStatus::IN_CONSULTATION->value,
                ])
                ->exists(),
        );

        // Outbox con eventos enviados y 3 pendientes demostrativos de Offline-First.
        $this->assertSame(42, OutboxTelemetryEvent::query()->where('status', OutboxTelemetryStatus::SENT)->count());
        $this->assertSame(3, OutboxTelemetryEvent::query()->where('status', OutboxTelemetryStatus::PENDING)->count());
    }

    public function test_escenario_demo_activa_alertas_mapa_postgis_y_garantiza_cero_pii_ley_25326(): void
    {
        $this->seed(DemoScenarioSeeder::class);

        $director = User::query()->where('email', 'director@centinela.local')->firstOrFail();
        $sanMiguel = Neighborhood::query()->where('name', 'San Miguel')->firstOrFail();

        $dashboardHtml = (string) $this->actingAs($director)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('8 barrios en riesgo alto de brote')
            ->assertSee('Casos febriles sobre el umbral (5 en 7 días)')
            ->assertSee('Lluvias por encima del umbral')
            ->assertSee('San Miguel')
            ->assertSee('Circuito Cinco')
            ->assertSee('Namqom')
            ->getContent();

        $geoResponse = $this->actingAs($director)
            ->getJson('/api/v1/geo/neighborhoods')
            ->assertOk()
            ->assertJsonPath('type', 'FeatureCollection');

        $features = collect($geoResponse->json('features'));
        $this->assertCount(113, $features);

        $sanMiguelFeature = $features->firstWhere('id', $sanMiguel->id);
        $this->assertNotNull($sanMiguelFeature);
        $this->assertSame('high', $sanMiguelFeature['properties']['risk_level']);
        $this->assertGreaterThanOrEqual(8, $sanMiguelFeature['properties']['febrile_cases_7d']);

        $geoRaw = (string) $geoResponse->getContent();
        $outboxPayloads = OutboxTelemetryEvent::query()
            ->pluck('payload')
            ->map(static fn (array $payload): string => json_encode($payload, JSON_THROW_ON_ERROR))
            ->implode("\n");

        $samplePatients = Patient::query()
            ->whereIn('dni', ['90000001', '90000101', '90000102', '90100100'])
            ->get();

        $this->assertCount(4, $samplePatients);

        foreach ($samplePatients as $patient) {
            foreach ([$patient->dni, $patient->first_name, $patient->last_name, (string) $patient->phone, $patient->address] as $pii) {
                $this->assertStringNotContainsString($pii, $outboxPayloads, "PII expuesta en Outbox: {$pii}");
                $this->assertStringNotContainsString($pii, $dashboardHtml, "PII expuesta en Dashboard: {$pii}");
                $this->assertStringNotContainsString($pii, $geoRaw, "PII expuesta en GeoJSON: {$pii}");
            }
        }
    }
}
