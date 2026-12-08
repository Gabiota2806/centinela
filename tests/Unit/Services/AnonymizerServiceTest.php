<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Enums\ConsultationStatus;
use App\Enums\TriagePriority;
use App\Enums\TriageStatus;
use App\Models\Consultation;
use App\Models\Neighborhood;
use App\Models\Patient;
use App\Models\Triage;
use App\Services\Telemetry\AnonymizerService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Pruebas unitarias de disociación irreversible y anonimización (Ley N° 25.326).
 * Referencia: docs/specs/00_contracts.md §4.1 y §5; docs/specs/geo/spec.md RF-GEO-04;
 * docs/compliance/ley_25326_audit.md (Hallazgos H-06 y H-07).
 */
class AnonymizerServiceTest extends TestCase
{
    private AnonymizerService $service;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('centinela.caps_code', 'CAPS-CODDA-01');
        config()->set('centinela.timezone', 'America/Argentina/Cordoba');
        $this->service = new AnonymizerService;
    }

    public function test_build_payload_cumple_contrato_estricto_y_excluye_toda_pii(): void
    {
        $referenceDate = CarbonImmutable::parse('2026-11-24 15:30:47', 'America/Argentina/Cordoba');
        Carbon::setTestNow($referenceDate);

        try {
            $neighborhood = new Neighborhood;
            $neighborhood->id = 14;
            $neighborhood->name = 'San Miguel';

            $patient = new Patient([
                'dni' => '38123456',
                'first_name' => 'Juan',
                'last_name' => 'Pérez',
                'birth_date' => '1990-05-10',
                'gender' => 'Masculino',
                'phone' => '+54 370 4998877',
                'address' => 'Av. 25 de Mayo 1450',
                'neighborhood_id' => 14,
            ]);
            $patient->id = 99;
            $patient->setRelation('neighborhood', $neighborhood);

            $triage = new Triage([
                'patient_id' => 99,
                'symptoms' => 'Paciente Juan Pérez DNI 38123456 vive con su hija Carla tel 3704 55 1199',
                'vital_signs' => [
                    'temperature' => 39.2,
                    'discriminators' => ['dengue_suspicion', 'headache', 'myalgia'],
                ],
                'algorithmic_priority' => TriagePriority::YELLOW,
                'final_priority' => TriagePriority::YELLOW,
                'status' => TriageStatus::COMPLETED,
            ]);
            $triage->setRelation('patient', $patient);

            $consultation = new Consultation([
                'diagnosis' => 'sospecha_dengue',
                'clinical_notes' => 'Control en 24hs - llamar a Juan Pérez 3704998877',
                'prescription' => 'Paracetamol 500mg',
                'status' => ConsultationStatus::COMPLETED,
                'completed_at' => $referenceDate,
            ]);

            $payload = $this->service->buildPayload($consultation, $triage);

            $expectedKeys = [
                'event_uuid',
                'caps_code',
                'neighborhood_id',
                'neighborhood_name',
                'age_group',
                'triage_priority',
                'presumptive_diagnosis',
                'symptoms_summary',
                'temperature_c',
                'recorded_at',
            ];

            $this->assertSame($expectedKeys, array_keys($payload));
            $this->assertTrue(Str::isUuid($payload['event_uuid']));
            $this->assertSame('CAPS-CODDA-01', $payload['caps_code']);
            $this->assertSame(14, $payload['neighborhood_id']);
            $this->assertSame('San Miguel', $payload['neighborhood_name']);
            $this->assertSame('adulto', $payload['age_group']);
            $this->assertSame('yellow', $payload['triage_priority']);
            $this->assertSame('sospecha_dengue', $payload['presumptive_diagnosis']);
            $this->assertSame('dengue_suspicion_headache_myalgia', $payload['symptoms_summary']);
            // H-07: temperatura redondeada a 0,5 °C y fecha truncada al inicio del día
            $this->assertSame(39.0, $payload['temperature_c']);
            $this->assertSame('2026-11-24T00:00:00-03:00', $payload['recorded_at']);

            // Garantía Ley N° 25.326: ninguna clave ni valor identificatorio en el JSON final
            $forbiddenKeys = [
                'dni',
                'first_name',
                'last_name',
                'full_name',
                'phone',
                'address',
                'birth_date',
                'patient_id',
                'clinical_notes',
                'prescription',
            ];
            foreach ($forbiddenKeys as $key) {
                $this->assertArrayNotHasKey($key, $payload);
            }

            $serialized = json_encode($payload, JSON_THROW_ON_ERROR);
            foreach (['38123456', 'Juan', 'Pérez', 'Carla', '1199', '4998877', '25 de Mayo', '1990-05-10'] as $piiValue) {
                $this->assertStringNotContainsString($piiValue, $serialized);
            }
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_catalogo_cerrado_nunca_filtra_texto_libre_ni_nombres_de_terceros_h06(): void
    {
        $neighborhood = new Neighborhood;
        $neighborhood->id = 7;
        $neighborhood->name = 'Guadalupe';

        $patient = new Patient([
            'dni' => '31222333',
            'first_name' => 'Rosa',
            'last_name' => 'Maidana',
            'birth_date' => '1980-04-12',
            'neighborhood_id' => 7,
        ]);
        $patient->setRelation('neighborhood', $neighborhood);

        // Sin discriminadores marcados, pero con texto libre lleno de nombres de terceros y teléfonos en grupos cortos
        $triageWithVitals = new Triage([
            'symptoms' => 'Vive con su hija Carla Benítez, llamar al 3704 55 1199 o a su vecino Roberto',
            'vital_signs' => [
                'temperature' => 38.8,
                'spo2' => 91,
                'discriminators' => ['texto_no_catalogado_carla'],
            ],
            'algorithmic_priority' => TriagePriority::ORANGE,
            'final_priority' => TriagePriority::ORANGE,
            'status' => TriageStatus::COMPLETED,
        ]);
        $triageWithVitals->setRelation('patient', $patient);

        $consultation = new Consultation([
            'diagnosis' => 'sindrome_febril_inespecifico',
            'status' => ConsultationStatus::COMPLETED,
            'completed_at' => CarbonImmutable::parse('2026-11-24 18:42:19', 'America/Argentina/Cordoba'),
        ]);

        $payload = $this->service->buildPayload($consultation, $triageWithVitals);

        $this->assertSame('fiebre_alta_hipoxemia_moderada', $payload['symptoms_summary']);
        $this->assertStringNotContainsString('carla', strtolower($payload['symptoms_summary']));
        $this->assertStringNotContainsString('roberto', strtolower($payload['symptoms_summary']));
        $this->assertStringNotContainsString('1199', $payload['symptoms_summary']);

        // Sin discriminadores y con signos vitales normales -> fallback canónico del catálogo cerrado
        $triageSinHallazgos = new Triage([
            'symptoms' => 'Traído por su hermano Martín domicilio Belgrano 44',
            'vital_signs' => ['temperature' => 36.6, 'spo2' => 99],
            'algorithmic_priority' => TriagePriority::BLUE,
            'final_priority' => TriagePriority::BLUE,
            'status' => TriageStatus::COMPLETED,
        ]);
        $triageSinHallazgos->setRelation('patient', $patient);

        $payloadSinHallazgos = $this->service->buildPayload($consultation, $triageSinHallazgos);
        $this->assertSame(AnonymizerService::DEFAULT_SYMPTOMS_SUMMARY, $payloadSinHallazgos['symptoms_summary']);
        $this->assertStringNotContainsString('martin', strtolower($payloadSinHallazgos['symptoms_summary']));
    }

    public function test_generaliza_cuasi_identificadores_fecha_diaria_y_temperatura_media_decima_h07(): void
    {
        $this->assertSame(39.0, $this->service->normalizeTemperature(39.2));
        $this->assertSame(39.5, $this->service->normalizeTemperature(39.3));
        $this->assertSame(38.5, $this->service->normalizeTemperature(38.74));
        $this->assertSame(39.0, $this->service->normalizeTemperature(38.75));
        $this->assertSame(34.0, $this->service->normalizeTemperature(34.1));
        $this->assertSame(43.0, $this->service->normalizeTemperature(42.9));
        $this->assertNull($this->service->normalizeTemperature(33.9));
        $this->assertNull($this->service->normalizeTemperature(43.1));

        $triage = new Triage([
            'vital_signs' => ['temperature' => 39.3, 'discriminators' => ['dengue_suspicion' => true]],
            'algorithmic_priority' => TriagePriority::YELLOW,
            'final_priority' => TriagePriority::YELLOW,
            'status' => TriageStatus::COMPLETED,
        ]);
        $consultation = new Consultation([
            'diagnosis' => 'sospecha_dengue',
            'status' => ConsultationStatus::COMPLETED,
            'completed_at' => CarbonImmutable::parse('2026-11-24 22:17:59', 'America/Argentina/Cordoba'),
        ]);

        $payload = $this->service->buildPayload($consultation, $triage);

        $this->assertSame(39.5, $payload['temperature_c']);
        $this->assertSame('2026-11-24T00:00:00-03:00', $payload['recorded_at']);
        $this->assertSame('dengue_suspicion', $payload['symptoms_summary']);
    }

    public function test_clasifica_correctamente_todos_los_grupos_etarios_en_bordes(): void
    {
        $now = CarbonImmutable::parse('2026-11-24', 'America/Argentina/Cordoba');

        $this->assertSame('infante', $this->service->resolveAgeGroup(CarbonImmutable::parse('2020-01-01'), $now));
        $this->assertSame('infante', $this->service->resolveAgeGroup(CarbonImmutable::parse('2015-11-24'), $now));
        $this->assertSame('adolescente', $this->service->resolveAgeGroup(CarbonImmutable::parse('2014-11-24'), $now));
        $this->assertSame('adolescente', $this->service->resolveAgeGroup(CarbonImmutable::parse('2009-11-24'), $now));
        $this->assertSame('adulto', $this->service->resolveAgeGroup(CarbonImmutable::parse('2008-11-24'), $now));
        $this->assertSame('adulto', $this->service->resolveAgeGroup(CarbonImmutable::parse('1967-11-24'), $now));
        $this->assertSame('mayor', $this->service->resolveAgeGroup(CarbonImmutable::parse('1966-11-24'), $now));
        $this->assertSame('mayor', $this->service->resolveAgeGroup(CarbonImmutable::parse('1945-06-15'), $now));
        $this->assertSame('adulto', $this->service->resolveAgeGroup(null, $now));
    }

    public function test_normaliza_diagnostico_desconocido_y_temperatura_fuera_de_rango(): void
    {
        $neighborhood = new Neighborhood;
        $neighborhood->id = 5;
        $neighborhood->name = 'Centro';

        $patient = new Patient([
            'dni' => '40111222',
            'first_name' => 'María',
            'last_name' => 'Gómez',
            'birth_date' => '1950-01-01',
            'phone' => '3704123456',
            'address' => 'Belgrano 200',
            'neighborhood_id' => 5,
        ]);
        $patient->setRelation('neighborhood', $neighborhood);

        $triage = new Triage([
            'symptoms' => 'María Gómez DNI 40111222 consulta por dolor abdominal leve',
            'vital_signs' => ['temperature' => 99.9],
            'algorithmic_priority' => TriagePriority::GREEN,
            'final_priority' => TriagePriority::GREEN,
            'status' => TriageStatus::COMPLETED,
        ]);
        $triage->setRelation('patient', $patient);

        $consultation = new Consultation([
            'diagnosis' => 'diagnostico_no_catalogado',
            'status' => ConsultationStatus::COMPLETED,
            'completed_at' => now(),
        ]);

        $payload = $this->service->buildPayload($consultation, $triage);

        $this->assertSame('otro_clinico', $payload['presumptive_diagnosis']);
        $this->assertNull($payload['temperature_c']);
        $this->assertSame('mayor', $payload['age_group']);
        $this->assertSame(AnonymizerService::DEFAULT_SYMPTOMS_SUMMARY, $payload['symptoms_summary']);
        $this->assertStringNotContainsString('40111222', $payload['symptoms_summary']);
        $this->assertStringNotContainsString('maria', $payload['symptoms_summary']);
        $this->assertStringNotContainsString('gomez', $payload['symptoms_summary']);
    }
}
