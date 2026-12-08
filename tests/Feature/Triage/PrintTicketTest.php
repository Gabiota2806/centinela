<?php

declare(strict_types=1);

namespace Tests\Feature\Triage;

use App\Enums\TriagePriority;
use App\Enums\TriageStatus;
use App\Livewire\Triage\EvaluatePatient;
use App\Livewire\Triage\PrintTicket;
use App\Models\Neighborhood;
use App\Models\Patient;
use App\Models\Triage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * CEN-37: ticket digital de triage (docs/specs/triage/spec.md RF-TRIAGE-07 y RF-TRIAGE-08).
 */
class PrintTicketTest extends TestCase
{
    use RefreshDatabase;

    private function triage(TriagePriority $priority = TriagePriority::YELLOW): Triage
    {
        $barrio = Neighborhood::factory()->create(['name' => 'San Miguel']);
        $paciente = Patient::factory()->create([
            'first_name' => 'Marta',
            'last_name' => 'Rodríguez',
            'dni' => '23456789',
            'neighborhood_id' => $barrio->id,
        ]);
        $enfermera = User::factory()->triageNurse()->create(['name' => 'Lucía Gómez']);

        return Triage::factory()->create([
            'patient_id' => $paciente->id,
            'user_id' => $enfermera->id,
            'algorithmic_priority' => $priority,
            'final_priority' => $priority,
            'target_wait_minutes' => $priority->targetWaitMinutes(),
        ]);
    }

    public function test_el_ticket_muestra_todos_los_datos_del_triage(): void
    {
        $triage = $this->triage();
        $numero = 'TR-'.str_pad((string) $triage->id, 5, '0', STR_PAD_LEFT);

        Livewire::actingAs(User::factory()->triageNurse()->create())
            ->test(PrintTicket::class)
            ->dispatch('triage-saved', triageId: $triage->id)
            ->assertSet('show', true)
            ->assertSee($numero)
            ->assertSee('M. R.')
            ->assertSee('***789')
            ->assertDontSee('Marta Rodríguez')
            ->assertDontSee('23456789')
            ->assertSee('San Miguel')
            ->assertSee($triage->created_at->timezone('America/Argentina/Cordoba')->format('d/m/Y H:i'))
            ->assertSee('60 min')
            ->assertSee('Lucía Gómez');
    }

    public function test_el_ticket_anonimiza_nombre_en_iniciales_y_dni_en_ultimos_tres_digitos_h10(): void
    {
        $this->assertSame('M. R.', PrintTicket::patientInitials('Marta', 'Rodríguez'));
        $this->assertSame('M. J. D. L. C.', PrintTicket::patientInitials('María José', 'De La Cruz'));
        $this->assertSame('—', PrintTicket::patientInitials('', ''));

        $this->assertSame('***789', PrintTicket::maskedDni('23456789'));
        $this->assertSame('***', PrintTicket::maskedDni('123'));
        $this->assertSame('***', PrintTicket::maskedDni(null));
    }

    /**
     * @return array<string, array{TriagePriority}>
     */
    public static function prioridades(): array
    {
        return array_combine(
            array_map(fn (TriagePriority $p) => $p->value, TriagePriority::cases()),
            array_map(fn (TriagePriority $p) => [$p], TriagePriority::cases()),
        );
    }

    #[DataProvider('prioridades')]
    public function test_el_ticket_muestra_el_nivel_y_color_mts(TriagePriority $priority): void
    {
        $triage = $this->triage($priority);

        Livewire::actingAs(User::factory()->triageNurse()->create())
            ->test(PrintTicket::class)
            ->dispatch('triage-saved', triageId: $triage->id)
            ->assertSee($priority->label())
            ->assertSee($priority->badgeClasses(), false)
            ->assertSee('data-mts-level="'.$priority->level().'"', false);
    }

    public function test_la_hora_de_ingreso_se_muestra_en_hora_local_de_formosa(): void
    {
        $this->travelTo(Carbon::parse('2026-11-16 21:28:00', 'UTC'));
        $triage = $this->triage();

        Livewire::actingAs(User::factory()->triageNurse()->create())
            ->test(PrintTicket::class)
            ->dispatch('triage-saved', triageId: $triage->id)
            ->assertSee('16/11/2026 18:28')
            ->assertDontSee('16/11/2026 21:28');
    }

    public function test_el_ticket_esta_cerrado_hasta_recibir_un_triage(): void
    {
        Livewire::actingAs(User::factory()->triageNurse()->create())
            ->test(PrintTicket::class)
            ->assertSet('show', false)
            ->assertDontSee('TR-');
    }

    public function test_el_ticket_incluye_el_formato_de_impresion_de_80_mm(): void
    {
        $triage = $this->triage();

        Livewire::actingAs(User::factory()->triageNurse()->create())
            ->test(PrintTicket::class)
            ->dispatch('triage-saved', triageId: $triage->id)
            ->assertSee('ticket-80mm', false)
            ->assertSee('window.print()', false);
    }

    public function test_admision_puede_abrir_el_ticket_pero_no_ve_ni_puede_ejecutar_override(): void
    {
        $triage = $this->triage();
        $numero = PrintTicket::ticketNumber($triage->id);

        $componente = Livewire::actingAs(User::factory()->admission()->create())
            ->test(PrintTicket::class)
            ->dispatch('triage-saved', triageId: $triage->id)
            ->assertSet('show', true)
            ->assertSee($numero)
            ->assertSee('M. R.')
            ->assertSee('***789')
            ->assertDontSee('Marta Rodríguez')
            ->assertDontSee('23456789')
            ->assertDontSee('Reclasificar prioridad (Override)');

        $componente->call('reclassify')
            ->assertForbidden();
    }

    public function test_enfermeria_ve_el_boton_de_reclasificar_y_puede_disparar_override(): void
    {
        $triage = $this->triage();

        Livewire::actingAs(User::factory()->triageNurse()->create())
            ->test(PrintTicket::class)
            ->dispatch('triage-saved', triageId: $triage->id)
            ->assertSet('show', true)
            ->assertSee('Reclasificar prioridad (Override)')
            ->call('reclassify')
            ->assertSet('show', false)
            ->assertDispatched('open-clinical-override', triageId: $triage->id);
    }

    public function test_usuario_sin_acceso_a_admision_ni_triage_recibe_403_en_print_ticket(): void
    {
        Gate::define('access-admission', fn () => false);
        Gate::define('access-triage', fn () => false);

        Livewire::actingAs(User::factory()->admission()->create())
            ->test(PrintTicket::class)
            ->assertForbidden();
    }

    public function test_registrar_un_triage_emite_el_evento_del_ticket(): void
    {
        $enfermera = User::factory()->triageNurse()->create();
        $paciente = Patient::factory()->create();

        Livewire::actingAs($enfermera)
            ->test(EvaluatePatient::class)
            ->call('selectPatient', $paciente->id)
            ->set('symptoms', 'Fiebre y cefalea desde hace 3 días')
            ->set('temperature', 39.5)
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('triage-saved', function (string $name, array $params) {
                return $params['triageId'] === Triage::query()->latest('id')->value('id');
            });
    }

    public function test_al_registrar_el_formulario_queda_limpio_para_el_siguiente_paciente(): void
    {
        $paciente = Patient::factory()->create(['first_name' => 'Carlos', 'last_name' => 'Villalba']);

        Livewire::actingAs(User::factory()->triageNurse()->create())
            ->test(EvaluatePatient::class)
            ->call('selectPatient', $paciente->id)
            ->set('symptoms', 'Fiebre y cefalea')
            ->set('temperature', 38.9)
            ->set('spo2', 97)
            ->set('discriminators.severe_pain', true)
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('patientId', null)
            ->assertSet('symptoms', '')
            ->assertSet('temperature', null)
            ->assertSet('spo2', null)
            ->assertSet('discriminators', [])
            ->assertSet('lastSavedTriageId', Triage::query()->latest('id')->value('id'));
    }

    public function test_la_confirmacion_de_guardado_sigue_visible_al_seguir_usando_la_pantalla(): void
    {
        $paciente = Patient::factory()->create(['first_name' => 'Carlos', 'last_name' => 'Villalba']);

        Livewire::actingAs(User::factory()->triageNurse()->create())
            ->test(EvaluatePatient::class)
            ->call('selectPatient', $paciente->id)
            ->set('symptoms', 'Fiebre y cefalea')
            ->call('save')
            ->set('searchPatient', 'Marta') // nueva petición: un flash de sesión ya se habría consumido
            ->assertSee('Triage registrado con éxito')
            ->assertSee('Carlos Villalba')
            ->assertSee('Ver ticket');
    }

    public function test_ver_ticket_vuelve_a_abrir_el_ultimo_triage_registrado(): void
    {
        $paciente = Patient::factory()->create();

        $componente = Livewire::actingAs(User::factory()->triageNurse()->create())
            ->test(EvaluatePatient::class)
            ->call('selectPatient', $paciente->id)
            ->set('symptoms', 'Fiebre y cefalea')
            ->call('save');

        $id = Triage::query()->latest('id')->value('id');

        $componente->call('showTicket')
            ->assertDispatched('triage-saved', triageId: $id);
    }

    public function test_si_faltan_datos_el_error_se_muestra_junto_al_boton_de_registrar(): void
    {
        Livewire::actingAs(User::factory()->triageNurse()->create())
            ->test(EvaluatePatient::class)
            ->call('save')
            ->assertHasErrors(['patientId', 'symptoms'])
            ->assertSee('No se pudo registrar el triage')
            ->assertSeeHtml('id="triage-save-errors"')
            ->assertNotDispatched('triage-saved');

        $this->assertSame(0, Triage::count());
    }

    public function test_la_pantalla_de_triage_incluye_el_ticket(): void
    {
        $this->actingAs(User::factory()->triageNurse()->create())
            ->get('/triage')
            ->assertOk()
            ->assertSeeLivewire(PrintTicket::class);
    }

    public function test_el_ticket_muestra_la_posicion_estimada_en_espera_y_nota_dinamica_y_la_actualiza_tras_override(): void
    {
        $enfermera = User::factory()->triageNurse()->create();

        // 1 paciente Rojo (#1) y 1 paciente Verde previo (#2) en espera
        Triage::factory()->create([
            'user_id' => $enfermera->id,
            'algorithmic_priority' => TriagePriority::RED,
            'final_priority' => TriagePriority::RED,
            'status' => TriageStatus::PENDING_CONSULTATION,
            'created_at' => now()->subMinutes(20),
        ]);

        Triage::factory()->create([
            'user_id' => $enfermera->id,
            'algorithmic_priority' => TriagePriority::GREEN,
            'final_priority' => TriagePriority::GREEN,
            'status' => TriageStatus::PENDING_CONSULTATION,
            'created_at' => now()->subMinutes(10),
        ]);

        // Nuevo triage Verde (#3)
        $triage = $this->triage(TriagePriority::GREEN);

        $componente = Livewire::actingAs($enfermera)
            ->test(PrintTicket::class)
            ->dispatch('triage-saved', triageId: $triage->id)
            ->assertSet('show', true)
            ->assertSee('Posición estimada en espera: #3')
            ->assertSee('puede variar según urgencias clínicas entrantes')
            ->assertSeeHtml('data-queue-position="3"');

        // Al reclasificar a Naranja por Clinical Override, sube al puesto #2 (detrás del Rojo)
        $triage->overridePriority(
            TriagePriority::ORANGE,
            'Deterioro clínico observado en sala de espera.',
            $enfermera
        );

        $componente->dispatch('triage-overridden', triageId: $triage->id)
            ->assertSee('Posición estimada en espera: #2')
            ->assertSeeHtml('data-queue-position="2"')
            ->assertSee(TriagePriority::ORANGE->label());
    }

    public function test_el_ticket_no_muestra_posicion_en_espera_si_el_triage_ya_fue_completado(): void
    {
        $triage = $this->triage(TriagePriority::YELLOW);
        $triage->update(['status' => TriageStatus::COMPLETED]);

        $this->assertNull($triage->estimatedQueuePosition());

        Livewire::actingAs(User::factory()->triageNurse()->create())
            ->test(PrintTicket::class)
            ->dispatch('triage-saved', triageId: $triage->id)
            ->assertSet('show', true)
            ->assertDontSee('Posición estimada en espera:');
    }

    public function test_la_posicion_estimada_coincide_con_el_orden_de_la_cola_medica_incluido_desempate_por_id(): void
    {
        $momento = now()->subMinutes(5);
        $prioridades = [
            TriagePriority::GREEN,
            TriagePriority::RED,
            TriagePriority::GREEN,
            TriagePriority::YELLOW,
            TriagePriority::RED,
        ];

        foreach ($prioridades as $prioridad) {
            Triage::factory()->create([
                'algorithmic_priority' => $prioridad,
                'final_priority' => $prioridad,
                'status' => TriageStatus::PENDING_CONSULTATION,
                'created_at' => $momento,
            ]);
        }

        $ordenEsperado = Triage::query()->medicalQueue()->pluck('id')->all();

        foreach ($ordenEsperado as $indice => $id) {
            $this->assertSame($indice + 1, Triage::findOrFail($id)->estimatedQueuePosition());
        }
    }
}
