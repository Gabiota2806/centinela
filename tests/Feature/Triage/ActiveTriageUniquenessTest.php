<?php

declare(strict_types=1);

namespace Tests\Feature\Triage;

use App\Enums\TriageStatus;
use App\Livewire\Patients\CreatePatient;
use App\Livewire\Triage\EvaluatePatient;
use App\Livewire\Triage\PrintTicket;
use App\Models\Neighborhood;
use App\Models\Patient;
use App\Models\Triage;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Garantiza que un paciente nunca pueda tener dos triages activos simultáneamente
 * ni por doble envío concurrente en Admisión/Triage ni a nivel de base de datos.
 */
class ActiveTriageUniquenessTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{TriageStatus}>
     */
    public static function estadosActivos(): array
    {
        return [
            'en espera de consulta' => [TriageStatus::PENDING_CONSULTATION],
            'llamado a consultorio' => [TriageStatus::CALLED],
            'en consulta médica' => [TriageStatus::IN_CONSULTATION],
        ];
    }

    public function test_el_indice_unico_parcial_en_postgresql_impide_dos_triages_activos_para_el_mismo_paciente(): void
    {
        $patient = Patient::factory()->create();
        $nurse = User::factory()->triageNurse()->create();

        Triage::factory()->create([
            'patient_id' => $patient->id,
            'user_id' => $nurse->id,
            'status' => TriageStatus::PENDING_CONSULTATION,
        ]);

        $this->expectException(UniqueConstraintViolationException::class);

        Triage::factory()->create([
            'patient_id' => $patient->id,
            'user_id' => $nurse->id,
            'status' => TriageStatus::PENDING_CONSULTATION,
        ]);
    }

    public function test_postgresql_permite_nuevo_triage_activo_cuando_los_anteriores_fueron_cerrados_o_cancelados(): void
    {
        $patient = Patient::factory()->create();
        $nurse = User::factory()->triageNurse()->create();

        Triage::factory()->create([
            'patient_id' => $patient->id,
            'user_id' => $nurse->id,
            'status' => TriageStatus::COMPLETED,
        ]);

        Triage::factory()->create([
            'patient_id' => $patient->id,
            'user_id' => $nurse->id,
            'status' => TriageStatus::CANCELLED,
        ]);

        $activo = Triage::factory()->create([
            'patient_id' => $patient->id,
            'user_id' => $nurse->id,
            'status' => TriageStatus::PENDING_CONSULTATION,
        ]);

        $this->assertNotNull($activo->id);
        $this->assertDatabaseCount('triages', 3);
    }

    public function test_dos_pestanas_abiertas_en_admision_no_pueden_registrar_dos_ingresos_activos_del_mismo_paciente(): void
    {
        $admission = User::factory()->admission()->create();
        $barrio = Neighborhood::factory()->create(['name' => 'San Miguel']);

        $datos = [
            'dni' => '31222333',
            'first_name' => 'Lucía',
            'last_name' => 'Pereyra',
            'birth_date' => '1991-04-12',
            'gender' => 'femenino',
            'phone' => '3704551122',
            'address' => 'Av. 25 de Mayo 450',
            'neighborhood_id' => $barrio->id,
            'temperature' => '37.2',
            'systolic_bp' => 120,
            'diastolic_bp' => 80,
            'heart_rate' => 78,
            'respiratory_rate' => 16,
            'spo2' => 98,
            'symptoms' => 'Cefalea moderada desde la mañana.',
        ];

        // Se cargan dos formularios en paralelo antes de guardar cualquiera de ellos.
        $pestanaA = Livewire::actingAs($admission)->test(CreatePatient::class);
        $pestanaB = Livewire::actingAs($admission)->test(CreatePatient::class);

        foreach ($datos as $campo => $valor) {
            $pestanaA->set($campo, $valor);
            $pestanaB->set($campo, $valor);
        }

        // La pestaña A completa el registro sin errores.
        $pestanaA->call('save')->assertHasNoErrors();

        $triageCreado = Triage::query()->firstOrFail();
        $ticket = PrintTicket::ticketNumber($triageCreado->id);

        // La pestaña B intenta guardar los mismos datos instantes después y queda bloqueada.
        $pestanaB->call('save')
            ->assertHasErrors(['dni'])
            ->assertSet('activeTriageId', $triageCreado->id)
            ->assertSet('activeTriageTicket', $ticket);

        $this->assertDatabaseCount('patients', 1);
        $this->assertDatabaseCount('triages', 1);
    }

    #[DataProvider('estadosActivos')]
    public function test_evaluate_patient_bloquea_crear_un_segundo_triage_si_el_paciente_ya_tiene_uno_activo(TriageStatus $estadoActivo): void
    {
        $nurse = User::factory()->triageNurse()->create();
        $patient = Patient::factory()->create();

        $activo = Triage::factory()->create([
            'patient_id' => $patient->id,
            'user_id' => $nurse->id,
            'status' => $estadoActivo,
        ]);

        Livewire::actingAs($nurse)
            ->test(EvaluatePatient::class, ['patient' => $patient])
            ->set('symptoms', 'Segundo intento de ingreso simultáneo')
            ->set('temperature', 37.0)
            ->set('systolic_bp', 120)
            ->set('diastolic_bp', 80)
            ->set('heart_rate', 80)
            ->set('respiratory_rate', 16)
            ->set('spo2', 99)
            ->call('save')
            ->assertHasErrors(['patientId'])
            ->assertSee('#'.PrintTicket::ticketNumber($activo->id));

        $this->assertDatabaseCount('triages', 1);
    }

    public function test_la_migracion_sanea_duplicados_activos_previos_conservando_el_mas_avanzado(): void
    {
        $patient = Patient::factory()->create();
        $nurse = User::factory()->triageNurse()->create();
        $migration = require database_path('migrations/2026_12_05_000001_add_unique_active_triage_index_to_triages_table.php');

        // Simula una base previa a la migración con dos triages activos del mismo paciente.
        $migration->down();

        $pendiente = Triage::factory()->create([
            'patient_id' => $patient->id,
            'user_id' => $nurse->id,
            'status' => TriageStatus::PENDING_CONSULTATION,
            'created_at' => now()->subMinutes(15),
        ]);

        $llamado = Triage::factory()->create([
            'patient_id' => $patient->id,
            'user_id' => $nurse->id,
            'status' => TriageStatus::CALLED,
            'created_at' => now()->subMinutes(5),
        ]);

        $migration->up();

        $this->assertSame(TriageStatus::CALLED, $llamado->fresh()->status);
        $this->assertSame(TriageStatus::CANCELLED, $pendiente->fresh()->status);

        $indexExists = DB::selectOne(
            "SELECT 1 AS ok FROM pg_indexes WHERE schemaname = 'centinela' AND indexname = 'uq_triages_one_active_per_patient'"
        );
        $this->assertNotNull($indexExists);
    }
}
