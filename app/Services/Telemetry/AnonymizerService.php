<?php

declare(strict_types=1);

namespace App\Services\Telemetry;

use App\Enums\OutboxTelemetryStatus;
use App\Models\Consultation;
use App\Models\OutboxTelemetryEvent;
use App\Models\Patient;
use App\Models\Triage;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;

/**
 * Servicio de disociación irreversible y anonimización clínica (Ley Nacional N° 25.326).
 *
 * Construye exclusivamente la lista blanca de campos del contrato §4.1 de
 * docs/specs/00_contracts.md, excluyendo de forma irreversible todo dato
 * identificatorio (DNI, nombre, apellido, teléfono, domicilio y fecha de nacimiento).
 *
 * Endurecimiento Privacy by Design (Hallazgos H-06 y H-07):
 * - `symptoms_summary` se construye estrictamente desde un catálogo cerrado de códigos
 *   clínicos MTS e indicadores numéricos estructurados (jamás desde el texto libre `symptoms`).
 * - `recorded_at` se trunca a granularidad de fecha (`00:00:00` hora local) y
 *   `temperature_c` se redondea a intervalos de 0,5 °C para mitigar cuasi-identificadores.
 */
class AnonymizerService
{
    /**
     * Catálogo canónico de diagnósticos presuntivos (docs/specs/00_contracts.md §5.1).
     *
     * @var list<string>
     */
    public const VALID_DIAGNOSES = [
        'sindrome_febril_inespecifico',
        'sospecha_dengue',
        'ira',
        'gastroenteritis',
        'traumatismo_herida',
        'hipertension_cardiovascular',
        'otro_clinico',
    ];

    /**
     * Catálogo cerrado de códigos permitidos en `symptoms_summary` (Ley N.º 25.326 · H-06).
     * Incluye únicamente discriminadores oficiales del motor Manchester (MTS) y banderas
     * fisiológicas derivadas de signos vitales numéricos; excluye todo texto libre.
     *
     * @var list<string>
     */
    public const ALLOWED_SYMPTOM_CODES = [
        // Discriminadores MTS — Nivel 1 (Rojo)
        'airway_obstruction',
        'airway_compromised',
        'apnea',
        'respiratory_arrest',
        'undetectable_pulse',
        'cardiac_arrest',
        'severe_shock',
        'convulsion_active',
        // Discriminadores MTS — Nivel 2 (Naranja)
        'severe_pain',
        'acute_dyspnea',
        'lethargy',
        'altered_consciousness',
        'shock',
        // Discriminadores MTS — Nivel 3 (Amarillo)
        'dengue_suspicion',
        'headache',
        'myalgia',
        'dengue_symptoms',
        'moderate_pain',
        'uncontrolled_minor_hemorrhage',
        'persistent_vomiting',
        // Discriminadores MTS — Nivel 4 (Verde)
        'mild_fever',
        'mild_pain',
        'mild_trauma',
        'mild_vomiting',
        'local_infection',
        // Discriminadores MTS — Nivel 5 (Azul)
        'routine_check',
        'stitches_removal',
        'administrative',
        'chronic_stable',
        // Indicadores estructurados derivados exclusivamente de signos vitales numéricos
        'hiperpirexia',
        'fiebre_alta',
        'febricula',
        'hipoxemia_critica',
        'hipoxemia_moderada',
        'desaturacion_leve',
        'hipotension_severa',
        'hipotension',
        'taquipnea_severa',
        'bradipnea_severa',
    ];

    public const DEFAULT_SYMPTOMS_SUMMARY = 'sin_discriminadores_registrados';

    private const CLINICAL_TEMP_MIN_C = 34.0;

    private const CLINICAL_TEMP_MAX_C = 43.0;

    /**
     * Construye el payload estrictamente disociado listo para transmisión al Hub FastAPI.
     *
     * @return array{
     *     event_uuid: string,
     *     caps_code: string,
     *     neighborhood_id: int,
     *     neighborhood_name: string,
     *     age_group: string,
     *     triage_priority: string,
     *     presumptive_diagnosis: string,
     *     symptoms_summary: string,
     *     temperature_c: float|null,
     *     recorded_at: string
     * }
     */
    public function buildPayload(Consultation $consultation, Triage $triage, ?string $eventUuid = null): array
    {
        if ($triage->exists) {
            $triage->loadMissing('patient.neighborhood');
        }

        /** @var Patient|null $patient */
        $patient = $triage->patient;
        $neighborhood = $patient?->neighborhood;

        $timezone = (string) config('centinela.timezone', 'America/Argentina/Cordoba');
        $recordedMoment = ($consultation->completed_at ?? now())->copy()->setTimezone($timezone);

        $priority = $triage->final_priority?->value
            ?? $triage->algorithmic_priority?->value
            ?? 'green';

        $vitalSigns = is_array($triage->vital_signs) ? $triage->vital_signs : [];

        return [
            'event_uuid' => $eventUuid ?? (string) Str::uuid(),
            'caps_code' => (string) config('centinela.caps_code', 'CAPS-CODDA-01'),
            'neighborhood_id' => (int) ($neighborhood?->id ?? $patient?->neighborhood_id ?? 0),
            'neighborhood_name' => (string) ($neighborhood?->name ?? 'Sin barrio asignado'),
            'age_group' => $this->resolveAgeGroup($patient?->birth_date, $recordedMoment),
            'triage_priority' => $priority,
            'presumptive_diagnosis' => $this->normalizeDiagnosis($consultation->diagnosis),
            'symptoms_summary' => $this->sanitizeSymptomsSummary($triage),
            'temperature_c' => $this->normalizeTemperature($vitalSigns['temperature'] ?? null),
            // H-07: truncado a fecha local (00:00:00) para eliminar precisión horaria cuasi-identificatoria
            'recorded_at' => $recordedMoment->startOfDay()->toIso8601String(),
        ];
    }

    /**
     * Registra de forma idempotente el evento anonimizado en la tabla Outbox en estado pending.
     */
    public function recordOutboxEvent(Consultation $consultation, Triage $triage): OutboxTelemetryEvent
    {
        if ($consultation->exists) {
            $existing = OutboxTelemetryEvent::query()
                ->where('consultation_id', $consultation->id)
                ->first();

            if ($existing !== null) {
                return $existing;
            }
        }

        $eventUuid = (string) Str::uuid();
        $payload = $this->buildPayload($consultation, $triage, $eventUuid);

        return OutboxTelemetryEvent::query()->create([
            'event_uuid' => $eventUuid,
            'consultation_id' => $consultation->exists ? $consultation->id : null,
            'payload' => $payload,
            'status' => OutboxTelemetryStatus::PENDING,
            'attempts' => 0,
        ]);
    }

    /**
     * Clasifica la fecha de nacimiento en uno de los 4 grupos etarios canónicos (§5.2).
     */
    public function resolveAgeGroup(?CarbonInterface $birthDate, ?CarbonInterface $referenceDate = null): string
    {
        if ($birthDate === null) {
            return 'adulto';
        }

        $reference = $referenceDate ?? now();

        if ($birthDate->isAfter($reference)) {
            return 'infante';
        }

        $age = (int) floor($birthDate->diffInYears($reference));

        return match (true) {
            $age < 12 => 'infante',
            $age < 18 => 'adolescente',
            $age < 60 => 'adulto',
            default => 'mayor',
        };
    }

    /**
     * Normaliza el diagnóstico presuntivo contra el catálogo canónico (§5.1).
     */
    public function normalizeDiagnosis(?string $diagnosis): string
    {
        $normalized = strtolower(trim((string) $diagnosis));

        if (in_array($normalized, self::VALID_DIAGNOSES, true)) {
            return $normalized;
        }

        return 'otro_clinico';
    }

    /**
     * Extrae, valida en rango fisiológico [34.0, 43.0] °C y redondea la temperatura a 0,5 °C (H-07).
     */
    public function normalizeTemperature(mixed $rawTemperature): ?float
    {
        if ($rawTemperature === null || $rawTemperature === '' || ! is_numeric($rawTemperature)) {
            return null;
        }

        $raw = (float) $rawTemperature;

        if ($raw < self::CLINICAL_TEMP_MIN_C || $raw > self::CLINICAL_TEMP_MAX_C) {
            return null;
        }

        $rounded = round($raw * 2) / 2;

        return max(self::CLINICAL_TEMP_MIN_C, min(self::CLINICAL_TEMP_MAX_C, $rounded));
    }

    /**
     * Construye el resumen clínico sintético únicamente desde el catálogo cerrado (H-06).
     * Jamás lee ni deriva tokens del campo de texto libre `triages.symptoms`.
     */
    private function sanitizeSymptomsSummary(Triage $triage): string
    {
        $vitalSigns = is_array($triage->vital_signs) ? $triage->vital_signs : [];
        $tokens = $this->extractAllowedDiscriminators($vitalSigns['discriminators'] ?? null);

        if ($tokens === []) {
            $tokens = $this->deriveVitalSignFlags($vitalSigns);
        }

        if ($tokens === []) {
            return self::DEFAULT_SYMPTOMS_SUMMARY;
        }

        return Str::limit(implode('_', array_values(array_unique($tokens))), 120, '');
    }

    /**
     * Filtra los discriminadores contra la lista blanca estricta `ALLOWED_SYMPTOM_CODES`.
     *
     * @return list<string>
     */
    private function extractAllowedDiscriminators(mixed $rawDiscriminators): array
    {
        if (! is_array($rawDiscriminators) || $rawDiscriminators === []) {
            return [];
        }

        $allowed = [];

        foreach ($rawDiscriminators as $key => $value) {
            $candidate = null;

            if (is_int($key) && is_string($value)) {
                $candidate = strtolower(trim($value));
            } elseif (is_string($key) && (bool) $value) {
                $candidate = strtolower(trim($key));
            }

            if ($candidate !== null && in_array($candidate, self::ALLOWED_SYMPTOM_CODES, true)) {
                $allowed[] = $candidate;
            }
        }

        return $allowed;
    }

    /**
     * Deriva indicadores del catálogo cerrado exclusivamente a partir de signos vitales numéricos.
     *
     * @param  array<string, mixed>  $vitalSigns
     * @return list<string>
     */
    private function deriveVitalSignFlags(array $vitalSigns): array
    {
        $flags = [];

        if (isset($vitalSigns['temperature']) && is_numeric($vitalSigns['temperature'])) {
            $temp = (float) $vitalSigns['temperature'];
            if ($temp >= self::CLINICAL_TEMP_MIN_C && $temp <= self::CLINICAL_TEMP_MAX_C) {
                if ($temp >= 40.5) {
                    $flags[] = 'hiperpirexia';
                } elseif ($temp >= 38.5) {
                    $flags[] = 'fiebre_alta';
                } elseif ($temp >= 37.5) {
                    $flags[] = 'febricula';
                }
            }
        }

        if (isset($vitalSigns['spo2']) && is_numeric($vitalSigns['spo2'])) {
            $spo2 = (int) $vitalSigns['spo2'];
            if ($spo2 > 0 && $spo2 < 85) {
                $flags[] = 'hipoxemia_critica';
            } elseif ($spo2 >= 85 && $spo2 <= 92) {
                $flags[] = 'hipoxemia_moderada';
            } elseif ($spo2 >= 93 && $spo2 <= 94) {
                $flags[] = 'desaturacion_leve';
            }
        }

        if (isset($vitalSigns['systolic_bp']) && is_numeric($vitalSigns['systolic_bp'])) {
            $sbp = (int) $vitalSigns['systolic_bp'];
            if ($sbp > 0 && $sbp < 70) {
                $flags[] = 'hipotension_severa';
            } elseif ($sbp >= 70 && $sbp < 90) {
                $flags[] = 'hipotension';
            }
        }

        if (isset($vitalSigns['respiratory_rate']) && is_numeric($vitalSigns['respiratory_rate'])) {
            $rr = (int) $vitalSigns['respiratory_rate'];
            if ($rr > 35) {
                $flags[] = 'taquipnea_severa';
            } elseif ($rr > 0 && $rr < 10) {
                $flags[] = 'bradipnea_severa';
            }
        }

        return $flags;
    }
}
