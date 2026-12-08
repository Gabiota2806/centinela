<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ConsultationStatus;
use App\Enums\OutboxTelemetryStatus;
use App\Enums\PresumptiveDiagnosis;
use App\Enums\TriagePriority;
use App\Enums\TriageStatus;
use App\Events\HighEpidemiologicalRiskDetected;
use App\Exceptions\ImmutableModelException;
use App\Livewire\Admin\EpidemiologySettings;
use App\Livewire\Dashboard\EpidemiologicalAlerts;
use App\Livewire\Doctor\ConsultationRoom;
use App\Livewire\Doctor\MedicalQueue;
use App\Livewire\Map\NeighborhoodDetailModal;
use App\Livewire\Patients\CreatePatient;
use App\Livewire\Patients\PatientDirectory;
use App\Livewire\Triage\ClinicalOverrideModal;
use App\Livewire\Triage\EvaluatePatient;
use App\Livewire\Triage\PrintTicket;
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
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * CEN-66: matriz integral end-to-end que encadena todos los módulos de Centinela
 * desde admisión y triage MTS hasta consultorio, Outbox disociado, sincronización
 * climática/predictiva, API geoespacial PostGIS, panel de alertas, RBAC y hardening.
 */
class FullSystemE2ETest extends TestCase
{
    use RefreshDatabase;

    private User $admission;

    private User $triageNurse;

    private User $doctor;

    private User $director;

    private Neighborhood $sanMiguel;

    private Neighborhood $centro;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-11-28 15:00:00', 'UTC'));
        Cache::flush();

        config()->set('centinela.caps_code', 'CAPS-CODDA-01');
        config()->set('centinela.timezone', 'America/Argentina/Cordoba');
        config()->set('centinela.hub.url', 'http://hub_analytics:8001');
        config()->set('centinela.hub.api_key', 'e2e-caps-secret-key');
        config()->set('centinela.hub.timeout_seconds', 5);
        config()->set('services.open_meteo.base_url', 'https://api.open-meteo.com/v1/forecast');

        $this->seed(DemoSeeder::class);

        $this->admission = User::query()->where('email', 'admision@centinela.local')->firstOrFail();
        $this->triageNurse = User::query()->where('email', 'triage@centinela.local')->firstOrFail();
        $this->doctor = User::query()->where('email', 'medico@centinela.local')->firstOrFail();
        $this->director = User::query()->where('email', 'director@centinela.local')->firstOrFail();

        $this->sanMiguel = Neighborhood::query()->where('name', 'San Miguel')->firstOrFail();
        $this->centro = Neighborhood::query()->where('name', 'Centro')->firstOrFail();
    }

    public function test_flujo_integral_admision_triage_override_consultorio_outbox_clima_hub_mapa_y_alertas(): void
    {
        $sanMiguelId = $this->sanMiguel->id;
        $centroId = $this->centro->id;

        Http::fake([
            'http://hub_analytics:8001/api/v1/telemetry' => function (Request $request) {
                return Http::response([
                    'status' => 'accepted',
                    'event_uuid' => $request['event_uuid'],
                ], 202);
            },
            'https://api.open-meteo.com/v1/forecast*' => Http::response([
                'latitude' => -26.18,
                'longitude' => -58.17,
                'daily' => [
                    'time' => [
                        '2026-11-22',
                        '2026-11-23',
                        '2026-11-24',
                        '2026-11-25',
                        '2026-11-26',
                        '2026-11-27',
                        '2026-11-28',
                    ],
                    'temperature_2m_max' => [33.5, 34.2, 32.8, 31.4, 33.9, 34.8, 35.1],
                    'temperature_2m_min' => [22.1, 23.0, 22.4, 21.8, 22.7, 23.5, 24.0],
                    'precipitation_sum' => [4.0, 12.5, 26.0, 15.5, 0.0, 3.0, 0.0],
                    'relative_humidity_2m_mean' => [74.0, 81.0, 88.0, 84.0, 76.0, 79.0, 80.0],
                ],
            ], 200),
            'http://hub_analytics:8001/api/v1/neighborhoods/risks*' => Http::response([
                'items' => [
                    [
                        'neighborhood_id' => $sanMiguelId,
                        'risk_class' => 2,
                        'risk_level' => 'high',
                        'risk_score' => 0.8842,
                        'probabilities' => ['low' => 0.0310, 'moderate' => 0.0848, 'high' => 0.8842],
                        'model_version' => 'rf-v1.0',
                        'predicted_at' => '2026-11-28T12:00:00-03:00',
                    ],
                    [
                        'neighborhood_id' => $centroId,
                        'risk_class' => 0,
                        'risk_level' => 'low',
                        'risk_score' => 0.0910,
                        'probabilities' => ['low' => 0.8120, 'moderate' => 0.0970, 'high' => 0.0910],
                        'model_version' => 'rf-v1.0',
                        'predicted_at' => '2026-11-28T12:00:00-03:00',
                    ],
                ],
                'model_version' => 'rf-v1.0',
                'predicted_at' => '2026-11-28T12:00:00-03:00',
            ], 200),
        ]);

        // Paciente previo en cola con menor gravedad (Verde, llegado 40 min antes) para validar orden MTS > FIFO.
        $earlierPatient = Patient::factory()->create([
            'dni' => '41000111',
            'first_name' => 'Pedro',
            'last_name' => 'Gómez',
            'neighborhood_id' => $this->centro->id,
        ]);
        $earlierTriage = Triage::factory()->create([
            'patient_id' => $earlierPatient->id,
            'user_id' => $this->admission->id,
            'algorithmic_priority' => TriagePriority::GREEN,
            'final_priority' => TriagePriority::GREEN,
            'target_wait_minutes' => 120,
            'status' => TriageStatus::PENDING_CONSULTATION,
            'created_at' => now()->subMinutes(40),
        ]);

        // 1. ADMISIÓN: alta unificada de paciente + cálculo MTS + ticket + padrón + bloqueo duplicado.
        $createComponent = Livewire::actingAs($this->admission)
            ->test(CreatePatient::class)
            ->set('dni', '42888111')
            ->set('first_name', 'Ezequiel')
            ->set('last_name', 'Benítez')
            ->set('birth_date', '1992-05-14')
            ->set('gender', 'masculino')
            ->set('phone', '3704-612345')
            ->set('address', 'Av. 25 de Mayo 1450')
            ->set('neighborhood_id', $sanMiguelId)
            ->set('temperature', '39.4')
            ->set('systolic_bp', 118)
            ->set('diastolic_bp', 76)
            ->set('heart_rate', 102)
            ->set('respiratory_rate', 18)
            ->set('spo2', 97)
            ->set('symptoms', 'Fiebre alta hace 48 horas con cefalea retroocular y mialgias intensas')
            ->set('discriminators.dengue_suspicion', true)
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('createdPriorityLabel', TriagePriority::YELLOW->label())
            ->assertSet('createdTargetWaitMinutes', 60);

        $patient = Patient::query()->where('dni', '42888111')->firstOrFail();
        $triage = Triage::query()->where('patient_id', $patient->id)->firstOrFail();
        $ticketNumber = PrintTicket::ticketNumber($triage->id);

        $createComponent->assertDispatched('triage-saved', triageId: $triage->id);
        $this->assertSame(TriagePriority::YELLOW, $triage->algorithmic_priority);
        $this->assertSame(TriagePriority::YELLOW, $triage->final_priority);
        $this->assertSame(TriageStatus::PENDING_CONSULTATION, $triage->status);

        // Bloqueo de ingreso duplicado por DNI con triage activo.
        Livewire::actingAs($this->admission)
            ->test(CreatePatient::class)
            ->set('dni', '42888111')
            ->call('save')
            ->assertHasErrors(['dni']);

        // Visualización de ticket digital anonimizado (H-10) y búsqueda en padrón.
        Livewire::actingAs($this->admission)
            ->test(PrintTicket::class)
            ->dispatch('triage-saved', triageId: $triage->id)
            ->assertSet('show', true)
            ->assertSee($ticketNumber)
            ->assertSee('E. B.')
            ->assertSee('***111')
            ->assertDontSee('Ezequiel Benítez')
            ->assertDontSee('42888111');

        Livewire::actingAs($this->admission)
            ->test(PatientDirectory::class)
            ->set('search', '42888111')
            ->assertSee('Ezequiel Benítez')
            ->assertSee('San Miguel');

        // 2. ENFERMERÍA: re-evaluación de signos vitales + Clinical Override auditado e inmutable.
        Livewire::actingAs($this->triageNurse)
            ->test(EvaluatePatient::class)
            ->call('startEditing', $triage->id)
            ->set('temperature', 39.6)
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('triage-updated', triageId: $triage->id);

        $triage->refresh();
        $this->assertSame(39.6, (float) $triage->vital_signs['temperature']);

        Livewire::actingAs($this->triageNurse)
            ->test(ClinicalOverrideModal::class)
            ->dispatch('open-clinical-override', triageId: $triage->id)
            ->assertSet('show', true)
            ->set('newPriority', TriagePriority::ORANGE->value)
            ->set('reason', 'Evolución rápida con dolor abdominal intenso y signos de alarma de dengue')
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('triage-overridden', triageId: $triage->id);

        $triage->refresh();
        $this->assertSame(TriagePriority::YELLOW, $triage->algorithmic_priority);
        $this->assertSame(TriagePriority::ORANGE, $triage->final_priority);
        $this->assertTrue($triage->is_override);
        $this->assertSame(10, $triage->target_wait_minutes);

        $auditLog = TriageAuditLog::query()->where('triage_id', $triage->id)->firstOrFail();
        $this->assertSame(TriagePriority::YELLOW, $auditLog->original_priority);
        $this->assertSame(TriagePriority::ORANGE, $auditLog->overridden_priority);
        $this->assertSame($this->triageNurse->id, $auditLog->user_id);

        // Inmutabilidad médico-legal del log de auditoría.
        try {
            $auditLog->update(['override_reason' => 'Intento de alteración']);
            $this->fail('Se permitió actualizar un TriageAuditLog inmutable.');
        } catch (ImmutableModelException) {
            $this->addToAssertionCount(1);
        }

        try {
            $auditLog->delete();
            $this->fail('Se permitió eliminar un TriageAuditLog inmutable.');
        } catch (ImmutableModelException) {
            $this->addToAssertionCount(1);
        }

        // 3. MÉDICO DE GUARDIA: ordenamiento MTS > FIFO, ciclo de llamado/retorno e ingreso a consultorio.
        $originalCreatedAt = $triage->created_at?->toIso8601String();

        Livewire::actingAs($this->doctor)
            ->test(MedicalQueue::class)
            ->assertSeeInOrder([$ticketNumber, PrintTicket::ticketNumber($earlierTriage->id)])
            ->call('callPatient', $triage->id)
            ->assertSet('noticeType', 'success');

        $triage->refresh();
        $this->assertSame(TriageStatus::CALLED, $triage->status);

        // Retorno a cola conservando created_at FIFO original.
        Livewire::actingAs($this->doctor)
            ->test(MedicalQueue::class)
            ->call('returnToQueue', $triage->id)
            ->assertSet('noticeType', 'success');

        $triage->refresh();
        $this->assertSame(TriageStatus::PENDING_CONSULTATION, $triage->status);
        $this->assertSame($originalCreatedAt, $triage->created_at?->toIso8601String());

        // Nuevo llamado + ingreso a consultorio.
        Livewire::actingAs($this->doctor)
            ->test(MedicalQueue::class)
            ->call('callPatient', $triage->id)
            ->call('startConsultation', $triage->id)
            ->assertRedirect(route('consultations.show', $triage));

        $triage->refresh();
        $this->assertSame(TriageStatus::IN_CONSULTATION, $triage->status);

        $consultation = Consultation::query()->where('triage_id', $triage->id)->firstOrFail();
        $this->assertSame(ConsultationStatus::IN_PROGRESS, $consultation->status);
        $this->assertSame($this->doctor->id, $consultation->doctor_id);

        // 4. CONSULTORIO: validación diagnóstica obligatoria y cierre con despacho Outbox disociado.
        Livewire::actingAs($this->doctor)
            ->test(ConsultationRoom::class, ['triage' => $triage])
            ->call('save')
            ->assertHasErrors(['diagnosis'])
            ->set('diagnosis', PresumptiveDiagnosis::SOSPECHA_DENGUE->value)
            ->set('outcome', ConsultationStatus::COMPLETED->value)
            ->set('clinicalNotes', 'Hidratación oral abundante, laboratorio de control en 24 h y pautas de alarma.')
            ->set('prescription', 'Paracetamol 500 mg cada 8 horas ante fiebre; evitar AINEs.')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('consultations.index'));

        $triage->refresh();
        $consultation->refresh();
        $this->assertSame(TriageStatus::COMPLETED, $triage->status);
        $this->assertSame(ConsultationStatus::COMPLETED, $consultation->status);
        $this->assertSame('sospecha_dengue', $consultation->diagnosis);
        $this->assertNotNull($consultation->completed_at);

        // 5. TELEMETRÍA OUTBOX + PRIVACIDAD (LEY N° 25.326): evento enviado al Hub sin PII.
        $outboxEvent = OutboxTelemetryEvent::query()->where('consultation_id', $consultation->id)->firstOrFail();
        $this->assertSame(OutboxTelemetryStatus::SENT, $outboxEvent->status);
        $this->assertSame(1, $outboxEvent->attempts);
        $this->assertNotNull($outboxEvent->sent_at);
        $this->assertSame($sanMiguelId, $outboxEvent->payload['neighborhood_id']);
        $this->assertSame('San Miguel', $outboxEvent->payload['neighborhood_name']);
        $this->assertSame('orange', $outboxEvent->payload['triage_priority']);
        $this->assertSame('sospecha_dengue', $outboxEvent->payload['presumptive_diagnosis']);
        $this->assertSame('adulto', $outboxEvent->payload['age_group']);

        $serializedOutbox = json_encode($outboxEvent->payload, JSON_THROW_ON_ERROR);
        foreach (['42888111', 'Ezequiel', 'Benítez', '3704-612345', '25 de Mayo', '1992-05-14'] as $pii) {
            $this->assertStringNotContainsString($pii, $serializedOutbox, "Fuga de PII en payload Outbox: {$pii}");
        }

        Http::assertSent(function (Request $request) use ($outboxEvent): bool {
            return $request->url() === 'http://hub_analytics:8001/api/v1/telemetry'
                && $request->hasHeader('X-CAPS-Key', 'e2e-caps-secret-key')
                && $request['event_uuid'] === $outboxEvent->event_uuid
                && ! array_key_exists('dni', $request->data());
        });

        // 6. DIRECCIÓN: configuración epidemiológica, ingesta climática y sincronización predictiva del Hub.
        Livewire::actingAs($this->director)
            ->test(EpidemiologySettings::class)
            ->set('rain_threshold_mm', '35')
            ->set('time_lag_days', '10')
            ->set('febrile_alert_threshold', '1')
            ->set('high_risk_probability', '0.70')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('statusType', 'success');

        $this->assertSame(35.0, EpidemiologySetting::current()->rain_threshold_mm);
        $this->assertSame(1, EpidemiologySetting::current()->febrile_alert_threshold);

        $this->artisan('weather:fetch-daily', ['--days' => 7])->assertSuccessful();
        $this->assertSame(7, WeatherRecord::query()->count());
        $this->assertCount(7, Cache::get(OpenMeteoService::CONTINGENCY_CACHE_KEY, []));

        Event::fake([HighEpidemiologicalRiskDetected::class]);
        $this->artisan('epidemiology:sync-risk')->assertSuccessful();

        Event::assertDispatched(
            HighEpidemiologicalRiskDetected::class,
            fn (HighEpidemiologicalRiskDetected $event): bool => $event->neighborhood->id === $sanMiguelId
                && $event->riskScore === 0.8842
                && $event->modelVersion === 'rf-v1.0',
        );

        $this->sanMiguel->refresh();
        $this->assertSame('high', $this->sanMiguel->risk_level);
        $this->assertSame(0.8842, (float) $this->sanMiguel->risk_score);
        $this->assertNotNull($this->sanMiguel->risk_updated_at);

        // 7. API GEOESPACIAL POSTGIS (GeoJSON FeatureCollection) sin PII.
        $geoResponse = $this->actingAs($this->director)
            ->getJson('/api/v1/geo/neighborhoods')
            ->assertOk()
            ->assertJsonPath('type', 'FeatureCollection');

        $features = collect($geoResponse->json('features'));
        $this->assertCount(113, $features);

        $sanMiguelFeature = $features->firstWhere('id', $sanMiguelId);
        $this->assertNotNull($sanMiguelFeature);
        $this->assertSame('high', $sanMiguelFeature['properties']['risk_level']);
        $this->assertSame(0.8842, $sanMiguelFeature['properties']['risk_score']);
        $this->assertSame(1, $sanMiguelFeature['properties']['febrile_cases_7d']);
        $this->assertSame(1, $sanMiguelFeature['properties']['total_consultations_7d']);
        $this->assertIsArray($sanMiguelFeature['geometry']);
        $this->assertIsNumeric($sanMiguelFeature['properties']['centroid_lat']);
        $this->assertIsNumeric($sanMiguelFeature['properties']['centroid_lng']);

        $geoRaw = (string) $geoResponse->getContent();
        foreach (['42888111', 'Ezequiel', 'Benítez', '3704-612345', '25 de Mayo'] as $pii) {
            $this->assertStringNotContainsString($pii, $geoRaw);
        }

        // 8. DASHBOARD + ALERTAS + VISOR LEAFLET + MODAL DE BARRIO sin PII.
        $dashboardResponse = $this->actingAs($this->director)
            ->get('/inicio')
            ->assertOk()
            ->assertSeeLivewire(EpidemiologicalAlerts::class)
            ->assertSeeLivewire(NeighborhoodDetailModal::class)
            ->assertSee('data-centinela-map', false)
            ->assertSee('San Miguel')
            ->assertSee('Riesgo Alto')
            ->assertSee('Lluvias por encima del umbral')
            ->assertSee('Casos febriles sobre el umbral');

        $dashboardHtml = (string) $dashboardResponse->getContent();
        foreach (['42888111', 'Ezequiel', 'Benítez', '3704-612345', '25 de Mayo'] as $pii) {
            $this->assertStringNotContainsString($pii, $dashboardHtml);
        }

        Livewire::actingAs($this->director)
            ->test(NeighborhoodDetailModal::class)
            ->dispatch('open-neighborhood-detail', neighborhoodId: $sanMiguelId)
            ->assertSet('show', true)
            ->assertSee('San Miguel')
            ->assertSee('Riesgo Alto')
            ->assertSee('Activar bloqueo de foco')
            ->assertDontSee('Ezequiel')
            ->assertDontSee('42888111');
    }

    public function test_contingencia_offline_first_preserva_operacion_clinica_clima_y_recupera_outbox(): void
    {
        // Precargar estado local previo (clima y riesgo barrial) antes de la desconexión total.
        WeatherRecord::factory()->create([
            'recorded_date' => '2026-11-27',
            'precipitation_sum' => 18.0,
            'temperature_max' => 33.0,
            'temperature_min' => 22.0,
            'relative_humidity_mean' => 78.0,
        ]);
        app(OpenMeteoService::class)->refreshContingencyCache();

        $this->sanMiguel->forceFill([
            'risk_level' => 'moderate',
            'risk_score' => 0.5400,
            'risk_updated_at' => now()->subHours(2),
        ])->save();

        $hubOnline = false;

        Http::fake([
            'https://api.open-meteo.com/v1/forecast*' => static function (): never {
                throw new ConnectionException('Open-Meteo sin conectividad WAN');
            },
            'http://hub_analytics:8001/api/v1/telemetry' => function (Request $request) use (&$hubOnline) {
                if (! $hubOnline) {
                    throw new ConnectionException('Hub analítico temporalmente inalcanzable');
                }

                return Http::response([
                    'status' => 'accepted',
                    'event_uuid' => $request['event_uuid'],
                ], 202);
            },
            'http://hub_analytics:8001/api/v1/neighborhoods/risks*' => static function (): never {
                throw new ConnectionException('Hub analítico sin conectividad WAN');
            },
        ]);

        // 1. Atención clínica completa bajo corte total de internet/Hub.
        Livewire::actingAs($this->admission)
            ->test(CreatePatient::class)
            ->set('dni', '43999222')
            ->set('first_name', 'Sofía')
            ->set('last_name', 'Acosta')
            ->set('birth_date', '2001-09-10')
            ->set('gender', 'femenino')
            ->set('address', 'Calle Fontana 840')
            ->set('neighborhood_id', $this->sanMiguel->id)
            ->set('temperature', '38.9')
            ->set('systolic_bp', 115)
            ->set('diastolic_bp', 72)
            ->set('heart_rate', 96)
            ->set('respiratory_rate', 17)
            ->set('spo2', 98)
            ->set('symptoms', 'Fiebre persistente y malestar general')
            ->call('save')
            ->assertHasNoErrors();

        $triage = Triage::query()->latest('id')->firstOrFail();

        Livewire::actingAs($this->doctor)
            ->test(MedicalQueue::class)
            ->call('callPatient', $triage->id)
            ->call('startConsultation', $triage->id)
            ->assertRedirect(route('consultations.show', $triage));

        Livewire::actingAs($this->doctor)
            ->test(ConsultationRoom::class, ['triage' => $triage->fresh()])
            ->set('diagnosis', PresumptiveDiagnosis::SINDROME_FEBRIL_INESPECIFICO->value)
            ->set('outcome', ConsultationStatus::COMPLETED->value)
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('consultations.index'));

        $outbox = OutboxTelemetryEvent::query()->firstOrFail();
        $this->assertSame(OutboxTelemetryStatus::PENDING, $outbox->status);
        $this->assertSame(1, $outbox->attempts);
        $this->assertNotNull($outbox->last_error);
        $this->assertNull($outbox->sent_at);

        // 2. Comandos programados degradan sin fallo fatal preservando datos locales.
        $this->artisan('weather:fetch-daily')->assertSuccessful();
        $this->assertCount(1, app(OpenMeteoService::class)->getContingencyWeather());

        $this->artisan('epidemiology:sync-risk')->assertSuccessful();
        $this->sanMiguel->refresh();
        $this->assertSame('moderate', $this->sanMiguel->risk_level);
        $this->assertSame(0.54, (float) $this->sanMiguel->risk_score);

        // 3. Restablecimiento del Hub: comando Outbox sincroniza el evento pendiente.
        $hubOnline = true;
        $this->artisan('telemetry:dispatch-pending', ['--sync' => true])->assertSuccessful();

        $outbox->refresh();
        $this->assertSame(OutboxTelemetryStatus::SENT, $outbox->status);
        $this->assertSame(2, $outbox->attempts);
        $this->assertNull($outbox->last_error);
        $this->assertNotNull($outbox->sent_at);
    }

    public function test_ciclo_ausente_libera_bloqueo_y_permite_readmision_de_paciente_recurrente_sin_duplicar(): void
    {
        Livewire::actingAs($this->admission)
            ->test(CreatePatient::class)
            ->set('dni', '39777555')
            ->set('first_name', 'Carlos')
            ->set('last_name', 'Fernández')
            ->set('birth_date', '1988-03-20')
            ->set('gender', 'masculino')
            ->set('address', 'Belgrano 520')
            ->set('neighborhood_id', $this->centro->id)
            ->set('temperature', '37.8')
            ->set('systolic_bp', 120)
            ->set('diastolic_bp', 80)
            ->set('heart_rate', 82)
            ->set('respiratory_rate', 16)
            ->set('spo2', 99)
            ->set('symptoms', 'Febrícula y dolor de garganta')
            ->call('save')
            ->assertHasNoErrors();

        $firstTriage = Triage::query()->latest('id')->firstOrFail();

        Livewire::actingAs($this->doctor)
            ->test(MedicalQueue::class)
            ->call('callPatient', $firstTriage->id)
            ->call('markAbsent', $firstTriage->id)
            ->assertSet('noticeType', 'success');

        $firstTriage->refresh();
        $this->assertSame(TriageStatus::CANCELLED, $firstTriage->status);

        // Re-admisión por DNI: precarga demográfica automática y nuevo triage sin duplicar paciente.
        Livewire::actingAs($this->admission)
            ->test(CreatePatient::class)
            ->set('dni', '39777555')
            ->assertSet('isRecurringPatient', true)
            ->assertSet('first_name', 'Carlos')
            ->assertSet('last_name', 'Fernández')
            ->assertSet('activeTriageId', null)
            ->set('temperature', '38.6')
            ->set('systolic_bp', 122)
            ->set('diastolic_bp', 78)
            ->set('heart_rate', 90)
            ->set('respiratory_rate', 18)
            ->set('spo2', 98)
            ->set('symptoms', 'Regresa con aumento febril y decaimiento')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(1, Patient::query()->where('dni', '39777555')->count());
        $this->assertSame(2, Triage::query()->where('patient_id', $firstTriage->patient_id)->count());
    }

    public function test_derivacion_sipec_completa_triage_computa_en_geojson_y_genera_telemetria(): void
    {
        Http::fake([
            'http://hub_analytics:8001/api/v1/telemetry' => fn (Request $request) => Http::response([
                'status' => 'accepted',
                'event_uuid' => $request['event_uuid'],
            ], 202),
        ]);

        $patient = Patient::factory()->create([
            'dni' => '35111999',
            'neighborhood_id' => $this->sanMiguel->id,
        ]);
        $triage = Triage::factory()->create([
            'patient_id' => $patient->id,
            'user_id' => $this->triageNurse->id,
            'algorithmic_priority' => TriagePriority::RED,
            'final_priority' => TriagePriority::RED,
            'target_wait_minutes' => 0,
            'status' => TriageStatus::CALLED,
        ]);

        Livewire::actingAs($this->doctor)
            ->test(MedicalQueue::class)
            ->call('startConsultation', $triage->id)
            ->assertRedirect(route('consultations.show', $triage));

        Livewire::actingAs($this->doctor)
            ->test(ConsultationRoom::class, ['triage' => $triage->fresh()])
            ->set('diagnosis', PresumptiveDiagnosis::SOSPECHA_DENGUE->value)
            ->set('outcome', ConsultationStatus::REFERRED_SIPEC->value)
            ->set('clinicalNotes', 'Signos de alarma graves; se solicita traslado SIPEC a Hospital Central.')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('consultations.index'));

        $triage->refresh();
        $consultation = $triage->consultation()->firstOrFail();

        $this->assertSame(TriageStatus::COMPLETED, $triage->status);
        $this->assertSame(ConsultationStatus::REFERRED_SIPEC, $consultation->status);
        $this->assertDatabaseHas('outbox_telemetry_events', [
            'consultation_id' => $consultation->id,
            'status' => OutboxTelemetryStatus::SENT->value,
        ]);

        $geo = $this->actingAs($this->director)->getJson('/api/v1/geo/neighborhoods')->assertOk();
        $sanMiguelFeature = collect($geo->json('features'))->firstWhere('id', $this->sanMiguel->id);
        $this->assertSame(1, $sanMiguelFeature['properties']['febrile_cases_7d']);
        $this->assertSame(1, $sanMiguelFeature['properties']['total_consultations_7d']);
    }

    public function test_frontera_transversal_rbac_hardening_owasp_y_registro_cerrado(): void
    {
        // Registro público eliminado (Ley N° 25.326).
        $this->get('/register')->assertNotFound();
        $this->post('/register', ['name' => 'Externo', 'email' => 'ext@centinela.local'])->assertNotFound();

        // Matriz de restricciones RBAC entre los 5 roles.
        $admin = User::query()->where('email', 'admin@centinela.local')->firstOrFail();

        $this->actingAs($this->admission)->get('/triage')->assertForbidden();
        $this->actingAs($this->admission)->get('/consultas')->assertForbidden();
        $this->actingAs($this->admission)->get('/epidemiologia/configuracion')->assertForbidden();
        $this->actingAs($this->admission)->get('/personal')->assertForbidden();
        $this->actingAs($this->admission)->getJson('/api/v1/geo/neighborhoods')->assertForbidden();

        $this->actingAs($this->triageNurse)->get('/consultas')->assertForbidden();
        $this->actingAs($this->triageNurse)->get('/epidemiologia/configuracion')->assertForbidden();
        $this->actingAs($this->triageNurse)->get('/personal')->assertForbidden();
        $this->actingAs($this->triageNurse)->getJson('/api/v1/geo/neighborhoods')->assertOk();

        $this->actingAs($this->doctor)->get('/pacientes')->assertForbidden();
        $this->actingAs($this->doctor)->get('/pacientes/nuevo')->assertForbidden();
        $this->actingAs($this->doctor)->get('/epidemiologia/configuracion')->assertForbidden();
        $this->actingAs($this->doctor)->get('/personal')->assertForbidden();
        $this->actingAs($this->doctor)->getJson('/api/v1/geo/neighborhoods')->assertOk();

        $this->actingAs($this->director)->get('/personal')->assertForbidden();

        $this->actingAs($admin)->get('/personal')->assertOk();
        $this->actingAs($admin)->get('/pacientes')->assertForbidden();
        $this->actingAs($admin)->get('/triage')->assertForbidden();
        $this->actingAs($admin)->get('/consultas')->assertForbidden();
        $this->actingAs($admin)->get('/epidemiologia/configuracion')->assertForbidden();
        $this->actingAs($admin)->getJson('/api/v1/geo/neighborhoods')->assertForbidden();

        // Cabeceras defensivas OWASP en respuestas HTML y API JSON.
        $htmlResponse = $this->actingAs($this->director)->get('/inicio')->assertOk();
        $htmlResponse->assertHeader('X-Frame-Options', 'DENY');
        $htmlResponse->assertHeader('X-Content-Type-Options', 'nosniff');
        $htmlResponse->assertHeader('Content-Security-Policy');
        $htmlResponse->assertHeaderMissing('X-Powered-By');

        $apiResponse = $this->actingAs($this->director)->getJson('/api/v1/geo/neighborhoods')->assertOk();
        $apiResponse->assertHeader('X-Frame-Options', 'DENY');
        $apiResponse->assertHeader('X-Content-Type-Options', 'nosniff');
        $apiResponse->assertHeaderMissing('X-Powered-By');
    }
}
