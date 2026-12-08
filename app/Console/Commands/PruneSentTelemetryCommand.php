<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\OutboxTelemetryStatus;
use App\Models\OutboxTelemetryEvent;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Depuración periódica de eventos Outbox ya transmitidos al Hub Analítico (Ley N.º 25.326 · H-08).
 *
 * Elimina únicamente registros en estado `sent` cuya antigüedad supere el plazo configurado
 * (por defecto 30 días), preservando siempre los registros `pending` y `failed` para la
 * resiliencia Offline-First.
 */
class PruneSentTelemetryCommand extends Command
{
    protected $signature = 'telemetry:prune-sent
        {--days=30 : Antigüedad mínima en días de los eventos ya enviados a depurar}
        {--dry-run : Muestra cuántos registros se eliminarían sin borrarlos}';

    protected $description = 'Elimina eventos de outbox_telemetry_events ya enviados con antigüedad mayor al umbral configurado (Ley N.º 25.326).';

    public function handle(): int
    {
        $days = (int) $this->option('days');

        if ($days < 1) {
            $this->error('La opción --days debe ser un entero mayor o igual a 1.');

            return self::FAILURE;
        }

        $cutoff = Carbon::now()->subDays($days);

        $query = OutboxTelemetryEvent::query()
            ->where('status', OutboxTelemetryStatus::SENT->value)
            ->where(function ($subQuery) use ($cutoff): void {
                $subQuery
                    ->where(function ($sentQuery) use ($cutoff): void {
                        $sentQuery->whereNotNull('sent_at')->where('sent_at', '<', $cutoff);
                    })
                    ->orWhere(function ($fallbackQuery) use ($cutoff): void {
                        $fallbackQuery->whereNull('sent_at')->where('updated_at', '<', $cutoff);
                    });
            });

        if ((bool) $this->option('dry-run')) {
            $count = $query->count();
            $this->info("[dry-run] Se depurarían {$count} evento(s) Outbox enviados antes de {$cutoff->toDateTimeString()}.");

            return self::SUCCESS;
        }

        $deleted = $query->delete();

        Log::info('Depuración periódica de outbox_telemetry_events ejecutada.', [
            'deleted_count' => $deleted,
            'retention_days' => $days,
        ]);

        $this->info("Se depuraron {$deleted} evento(s) Outbox enviados con más de {$days} días.");

        return self::SUCCESS;
    }
}
