<?php

declare(strict_types=1);

namespace App\Services\Realtime;

use App\Events\ClinicalQueueUpdated;
use App\Events\EpidemiologyDashboardUpdated;
use App\Models\Triage;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Emisor resiliente de eventos WebSocket (Reverb).
 * Degrada en silencio si el servidor WebSocket no está disponible para preservar
 * la operación clínica Offline-First del nodo CAPS.
 */
class RealtimeBroadcaster
{
    public function clinicalQueueUpdated(Triage $triage, string $action = 'updated'): void
    {
        try {
            event(ClinicalQueueUpdated::fromTriage($triage, $action));
        } catch (Throwable $exception) {
            Log::warning('realtime.clinical_queue_broadcast_failed', [
                'triage_id' => $triage->id,
                'action' => $action,
                'error' => $exception->getMessage(),
            ]);
        }
    }

    public function epidemiologyUpdated(string $source = 'consultation'): void
    {
        try {
            event(new EpidemiologyDashboardUpdated($source));
        } catch (Throwable $exception) {
            Log::warning('realtime.epidemiology_broadcast_failed', [
                'source' => $source,
                'error' => $exception->getMessage(),
            ]);
        }
    }
}
