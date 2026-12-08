<?php

declare(strict_types=1);

namespace Tests\Feature\WaitingRoom;

use App\Enums\ConsultationStatus;
use App\Enums\TriagePriority;
use App\Enums\TriageStatus;
use App\Livewire\Triage\PrintTicket;
use App\Livewire\WaitingRoom\WaitingRoomDisplay;
use App\Models\Consultation;
use App\Models\Patient;
use App\Models\Triage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class WaitingRoomDisplayTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::forget(WaitingRoomDisplay::AVG_DURATION_CACHE_KEY);
    }

    public function test_la_pantalla_de_sala_de_espera_es_publica_y_no_expone_pii(): void
    {
        $patient = Patient::factory()->create([
            'dni' => '38999111',
            'first_name' => 'Claudio',
            'last_name' => 'Galeano Confidencial',
            'phone' => '3704-998877',
            'address' => 'Calle Secreta 456',
        ]);

        $called = Triage::factory()->create([
            'patient_id' => $patient->id,
            'final_priority' => TriagePriority::ORANGE,
            'algorithmic_priority' => TriagePriority::ORANGE,
            'status' => TriageStatus::CALLED,
            'symptoms' => 'Dolor torácico confidencial del paciente',
        ]);

        $response = $this->get('/sala-de-espera');

        $response
            ->assertOk()
            ->assertSeeLivewire(WaitingRoomDisplay::class)
            ->assertSee('Llamados a consultorio')
            ->assertSee('Próximos turnos en espera')
            ->assertSee(PrintTicket::ticketNumber($called->id))
            ->assertSee('data-centinela-ws-channel="caps.waiting-room"', false)
            ->assertSee('data-waiting-room-sound-toggle', false);

        $html = (string) $response->getContent();
        foreach (['38999111', 'Claudio', 'Galeano Confidencial', '3704-998877', 'Calle Secreta 456', 'Dolor torácico confidencial'] as $pii) {
            $this->assertStringNotContainsString($pii, $html, "La pantalla pública de sala de espera expuso PII: {$pii}");
        }
    }

    public function test_ordena_turnos_por_prioridad_mts_fifo_y_calcula_espera_estimada_dinamica(): void
    {
        $doctor = User::factory()->doctor()->create();

        // Sembrar 2 consultas cerradas de 12 minutos promedio en los últimos 7 días.
        foreach (range(1, 2) as $idx) {
            $doneTriage = Triage::factory()->create(['status' => TriageStatus::COMPLETED]);
            Consultation::factory()->create([
                'triage_id' => $doneTriage->id,
                'doctor_id' => $doctor->id,
                'status' => ConsultationStatus::COMPLETED,
                'started_at' => now()->subHours($idx)->subMinutes(12),
                'completed_at' => now()->subHours($idx),
            ]);
        }

        // Un paciente actualmente en consultorio (activa offset de turno en curso).
        Triage::factory()->create(['status' => TriageStatus::IN_CONSULTATION]);

        // Un paciente ya llamado.
        $called = Triage::factory()->create([
            'final_priority' => TriagePriority::YELLOW,
            'status' => TriageStatus::CALLED,
        ]);

        // Pacientes en espera con distintas prioridades.
        $green = Triage::factory()->create([
            'final_priority' => TriagePriority::GREEN,
            'status' => TriageStatus::PENDING_CONSULTATION,
            'created_at' => now()->subMinutes(40),
        ]);
        $red = Triage::factory()->create([
            'final_priority' => TriagePriority::RED,
            'status' => TriageStatus::PENDING_CONSULTATION,
            'created_at' => now()->subMinutes(2),
        ]);
        $yellow = Triage::factory()->create([
            'final_priority' => TriagePriority::YELLOW,
            'status' => TriageStatus::PENDING_CONSULTATION,
            'created_at' => now()->subMinutes(15),
        ]);

        // Completado y cancelado no deben mostrarse.
        $cancelled = Triage::factory()->create(['status' => TriageStatus::CANCELLED]);

        $component = Livewire::test(WaitingRoomDisplay::class);

        $component
            ->assertSee(PrintTicket::ticketNumber($called->id))
            ->assertSeeInOrder([
                '#1',
                PrintTicket::ticketNumber($red->id),
                'Atención inmediata',
                '#2',
                PrintTicket::ticketNumber($yellow->id),
                '#3',
                PrintTicket::ticketNumber($green->id),
            ])
            ->assertDontSee(PrintTicket::ticketNumber($cancelled->id))
            ->assertSee('En consultorio:');

        $this->assertSame(12, $component->get('averageConsultationMinutes'));

        $waiting = $component->get('waitingItems');
        $this->assertCount(3, $waiting);
        $this->assertSame(0, $waiting[0]['estimated_minutes']);
        $this->assertGreaterThan(0, $waiting[1]['estimated_minutes']);
        $this->assertGreaterThan($waiting[1]['estimated_minutes'], $waiting[2]['estimated_minutes']);
    }

    public function test_evento_tiempo_real_refresca_llamados_y_no_consulta_tabla_patients(): void
    {
        $triage = Triage::factory()->create([
            'final_priority' => TriagePriority::ORANGE,
            'status' => TriageStatus::PENDING_CONSULTATION,
        ]);

        $component = Livewire::test(WaitingRoomDisplay::class)
            ->assertSee('Aguardando próximo llamado')
            ->assertSee('En breve (< 10 min)');

        // El médico llama al paciente desde otra terminal.
        $triage->callForConsultation();

        DB::flushQueryLog();
        DB::enableQueryLog();

        $component
            ->dispatch('realtime-waiting-room')
            ->assertSee('Pasar a consultorio')
            ->assertSee(PrintTicket::ticketNumber($triage->id));

        $queries = collect(DB::getQueryLog())->pluck('query');
        DB::disableQueryLog();

        foreach ($queries as $sql) {
            $this->assertStringNotContainsString(
                '"patients"',
                strtolower($sql),
                'WaitingRoomDisplay nunca debe consultar la tabla patients (Ley N° 25.326).',
            );
        }
    }
}
