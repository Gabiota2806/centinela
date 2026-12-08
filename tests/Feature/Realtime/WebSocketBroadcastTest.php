<?php

declare(strict_types=1);

namespace Tests\Feature\Realtime;

use App\Enums\ConsultationStatus;
use App\Enums\PresumptiveDiagnosis;
use App\Enums\TriagePriority;
use App\Enums\TriageStatus;
use App\Events\ClinicalQueueUpdated;
use App\Events\EpidemiologyDashboardUpdated;
use App\Livewire\Admin\EpidemiologySettings;
use App\Livewire\Doctor\ConsultationRoom;
use App\Livewire\Doctor\MedicalQueue;
use App\Livewire\Patients\CreatePatient;
use App\Livewire\Triage\ClinicalOverrideModal;
use App\Livewire\Triage\EvaluatePatient;
use App\Models\Neighborhood;
use App\Models\Patient;
use App\Models\Triage;
use App\Models\User;
use App\Services\Realtime\RealtimeBroadcaster;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class WebSocketBroadcastTest extends TestCase
{
    use RefreshDatabase;

    public function test_alta_en_admision_emite_evento_realtime_sin_pii(): void
    {
        Event::fake([ClinicalQueueUpdated::class]);

        $admission = User::factory()->admission()->create();
        $neighborhood = Neighborhood::factory()->create();

        Livewire::actingAs($admission)
            ->test(CreatePatient::class)
            ->set('dni', '44123987')
            ->set('first_name', 'Luciano')
            ->set('last_name', 'Privado')
            ->set('birth_date', '1995-04-12')
            ->set('gender', 'masculino')
            ->set('address', 'Av. Privada 999')
            ->set('neighborhood_id', $neighborhood->id)
            ->set('temperature', '38.8')
            ->set('systolic_bp', 120)
            ->set('diastolic_bp', 78)
            ->set('heart_rate', 92)
            ->set('respiratory_rate', 18)
            ->set('spo2', 98)
            ->set('symptoms', 'Fiebre alta con cefalea')
            ->call('save')
            ->assertHasNoErrors();

        Event::assertDispatched(ClinicalQueueUpdated::class, function (ClinicalQueueUpdated $event): bool {
            $channels = array_map(static fn ($ch): string => $ch->name, $event->broadcastOn());
            $payload = json_encode($event->broadcastWith(), JSON_THROW_ON_ERROR);

            $this->assertContains('private-caps.clinical-queue', $channels);
            $this->assertContains('caps.waiting-room', $channels);
            $this->assertSame('clinical-queue.updated', $event->broadcastAs());
            $this->assertSame('created', $event->action);

            foreach (['44123987', 'Luciano', 'Privado', 'Av. Privada 999', 'Fiebre alta'] as $pii) {
                $this->assertStringNotContainsString($pii, $payload);
            }

            return true;
        });
    }

    public function test_acciones_de_triage_override_cola_y_consultorio_emiten_eventos_realtime(): void
    {
        Event::fake([ClinicalQueueUpdated::class, EpidemiologyDashboardUpdated::class]);

        $nurse = User::factory()->triageNurse()->create();
        $doctor = User::factory()->doctor()->create();
        $triage = Triage::factory()->create([
            'final_priority' => TriagePriority::GREEN,
            'algorithmic_priority' => TriagePriority::GREEN,
            'status' => TriageStatus::PENDING_CONSULTATION,
        ]);

        // 1. Override clínico en Triage.
        Livewire::actingAs($nurse)
            ->test(ClinicalOverrideModal::class)
            ->dispatch('open-clinical-override', triageId: $triage->id)
            ->set('newPriority', TriagePriority::ORANGE->value)
            ->set('reason', 'Descompensación en sala de espera con signos de alarma')
            ->call('save')
            ->assertHasNoErrors();

        // 2. Llamado + ingreso a consultorio desde Cola Médica.
        Livewire::actingAs($doctor)
            ->test(MedicalQueue::class)
            ->call('callPatient', $triage->id)
            ->call('startConsultation', $triage->id);

        // 3. Cierre de consulta -> actualiza cola clínica y panel epidemiológico.
        Livewire::actingAs($doctor)
            ->test(ConsultationRoom::class, ['triage' => $triage->fresh()])
            ->set('diagnosis', PresumptiveDiagnosis::SOSPECHA_DENGUE->value)
            ->set('outcome', ConsultationStatus::COMPLETED->value)
            ->call('save')
            ->assertHasNoErrors();

        Event::assertDispatched(ClinicalQueueUpdated::class, fn (ClinicalQueueUpdated $e): bool => $e->action === 'overridden');
        Event::assertDispatched(ClinicalQueueUpdated::class, fn (ClinicalQueueUpdated $e): bool => $e->action === 'called');
        Event::assertDispatched(ClinicalQueueUpdated::class, fn (ClinicalQueueUpdated $e): bool => $e->action === 'in_consultation');
        Event::assertDispatched(ClinicalQueueUpdated::class, fn (ClinicalQueueUpdated $e): bool => $e->action === 'completed');
        Event::assertDispatched(EpidemiologyDashboardUpdated::class, fn (EpidemiologyDashboardUpdated $e): bool => $e->source === 'consultation');
    }

    public function test_sync_epidemiologico_y_configuracion_emiten_evento_de_dashboard(): void
    {
        Event::fake([EpidemiologyDashboardUpdated::class]);

        $director = User::factory()->director()->create();
        $neighborhood = Neighborhood::factory()->create();

        Livewire::actingAs($director)
            ->test(EpidemiologySettings::class)
            ->set('rain_threshold_mm', '45')
            ->call('save')
            ->assertHasNoErrors();

        config()->set('centinela.hub.url', 'http://hub_analytics:8001');
        config()->set('centinela.hub.api_key', 'test-key');

        Http::fake([
            'http://hub_analytics:8001/api/v1/neighborhoods/risks*' => Http::response([
                'items' => [[
                    'neighborhood_id' => $neighborhood->id,
                    'risk_class' => 1,
                    'risk_level' => 'moderate',
                    'risk_score' => 0.55,
                    'model_version' => 'rf-v1.0',
                    'predicted_at' => now()->toIso8601String(),
                ]],
            ], 200),
        ]);

        $this->artisan('epidemiology:sync-risk')->assertSuccessful();

        Event::assertDispatched(EpidemiologyDashboardUpdated::class, fn (EpidemiologyDashboardUpdated $e): bool => $e->source === 'settings');
        Event::assertDispatched(EpidemiologyDashboardUpdated::class, fn (EpidemiologyDashboardUpdated $e): bool => $e->source === 'risk_sync');
    }

    public function test_autorizacion_de_canales_privados_respeta_roles_y_estado_activo(): void
    {
        config()->set('broadcasting.default', 'reverb');
        config()->set('broadcasting.connections.reverb.key', 'test-reverb-key');
        config()->set('broadcasting.connections.reverb.secret', 'test-reverb-secret');
        config()->set('broadcasting.connections.reverb.app_id', 'test-reverb-app');
        Broadcast::purge('reverb');
        require base_path('routes/channels.php');

        $admin = User::factory()->admin()->create();
        $admission = User::factory()->admission()->create();
        $nurse = User::factory()->triageNurse()->create();
        $doctor = User::factory()->doctor()->create();
        $director = User::factory()->director()->create();
        $deactivatedDoctor = User::factory()->doctor()->deactivated()->create();

        $authPayload = static fn (string $channel): array => [
            'socket_id' => '1234.5678',
            'channel_name' => "private-{$channel}",
        ];

        // Canal privado caps.clinical-queue: permitido para Triage, Médico y Dirección; denegado para Admisión, Admin e inactivos.
        foreach ([$nurse, $doctor, $director] as $allowed) {
            $this->actingAs($allowed)
                ->post('/broadcasting/auth', $authPayload('caps.clinical-queue'))
                ->assertOk()
                ->assertJsonStructure(['auth']);
        }
        foreach ([$admission, $admin] as $denied) {
            $this->actingAs($denied)->post('/broadcasting/auth', $authPayload('caps.clinical-queue'))->assertForbidden();
        }

        // Canal privado caps.epidemiology: permitido para Dirección, Médico y Triage; denegado para Admisión y Admin.
        foreach ([$director, $doctor, $nurse] as $allowed) {
            $this->actingAs($allowed)
                ->post('/broadcasting/auth', $authPayload('caps.epidemiology'))
                ->assertOk()
                ->assertJsonStructure(['auth']);
        }
        foreach ([$admission, $admin] as $denied) {
            $this->actingAs($denied)->post('/broadcasting/auth', $authPayload('caps.epidemiology'))->assertForbidden();
        }

        // Cuenta desactivada es bloqueada por EnsureUserIsActive.
        $this->actingAs($deactivatedDoctor)->post('/broadcasting/auth', $authPayload('caps.clinical-queue'))->assertRedirect('/ingresar');
    }

    public function test_vistas_operativas_incluyen_atributos_websocket_reverb(): void
    {
        $director = User::factory()->director()->create();

        $this->actingAs($director)->get('/consultas')
            ->assertOk()
            ->assertSee('data-centinela-ws-channel="caps.clinical-queue"', false);

        $this->actingAs($director)->get('/triage')
            ->assertOk()
            ->assertSee('data-centinela-ws-channel="caps.clinical-queue"', false);

        $this->actingAs($director)->get('/inicio')
            ->assertOk()
            ->assertSee('data-centinela-ws-channel="caps.epidemiology"', false)
            ->assertSee('data-centinela-ws-window-event="centinela:epidemiology-updated"', false);

        $this->get('/sala-de-espera')
            ->assertOk()
            ->assertSee('data-centinela-ws-channel="caps.waiting-room"', false);
    }

    public function test_broadcaster_degrada_en_silencio_si_reverb_falla(): void
    {
        Event::listen(ClinicalQueueUpdated::class, static function (): never {
            throw new RuntimeException('Reverb temporalmente caído');
        });

        $triage = Triage::factory()->create();

        // No debe lanzar excepción (Offline-First).
        app(RealtimeBroadcaster::class)->clinicalQueueUpdated($triage, 'created');

        $this->assertTrue(true);
    }

    public function test_triage_refresca_lista_al_recibir_evento_realtime(): void
    {
        $nurse = User::factory()->triageNurse()->create();

        $component = Livewire::actingAs($nurse)->test(EvaluatePatient::class);

        $patient = Patient::factory()->create(['first_name' => 'Mariana', 'last_name' => 'TiempoReal']);
        Triage::factory()->create([
            'patient_id' => $patient->id,
            'status' => TriageStatus::PENDING_CONSULTATION,
        ]);

        $component
            ->dispatch('realtime-clinical-queue')
            ->assertSee('Mariana TiempoReal');
    }
}
