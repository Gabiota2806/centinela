<?php

declare(strict_types=1);

namespace Tests\Feature\Telemetry;

use App\Enums\OutboxTelemetryStatus;
use App\Models\OutboxTelemetryEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Ley N.º 25.326 (Hallazgo H-08): depuración automática de eventos Outbox ya enviados.
 */
class PruneSentTelemetryCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_depura_unicamente_eventos_sent_antiguos_y_preserva_recientes_pendientes_y_fallidos(): void
    {
        $now = Carbon::parse('2026-12-07 03:30:00', 'UTC');
        $this->travelTo($now);

        $oldSent = OutboxTelemetryEvent::query()->create([
            'event_uuid' => (string) Str::uuid(),
            'payload' => ['caps_code' => 'CAPS-CODDA-01'],
            'status' => OutboxTelemetryStatus::SENT,
            'attempts' => 1,
            'sent_at' => $now->copy()->subDays(45),
        ]);

        $recentSent = OutboxTelemetryEvent::query()->create([
            'event_uuid' => (string) Str::uuid(),
            'payload' => ['caps_code' => 'CAPS-CODDA-01'],
            'status' => OutboxTelemetryStatus::SENT,
            'attempts' => 1,
            'sent_at' => $now->copy()->subDays(10),
        ]);

        $oldPending = OutboxTelemetryEvent::query()->create([
            'event_uuid' => (string) Str::uuid(),
            'payload' => ['caps_code' => 'CAPS-CODDA-01'],
            'status' => OutboxTelemetryStatus::PENDING,
            'attempts' => 3,
            'created_at' => $now->copy()->subDays(60),
            'updated_at' => $now->copy()->subDays(60),
        ]);

        $oldFailed = OutboxTelemetryEvent::query()->create([
            'event_uuid' => (string) Str::uuid(),
            'payload' => ['caps_code' => 'CAPS-CODDA-01'],
            'status' => OutboxTelemetryStatus::FAILED,
            'attempts' => 5,
            'created_at' => $now->copy()->subDays(60),
            'updated_at' => $now->copy()->subDays(60),
        ]);

        // Primero --dry-run no elimina nada
        $this->artisan('telemetry:prune-sent', ['--days' => 30, '--dry-run' => true])
            ->expectsOutputToContain('Se depurarían 1 evento(s)')
            ->assertSuccessful();

        $this->assertDatabaseHas('outbox_telemetry_events', ['id' => $oldSent->id]);

        // Ejecución real: elimina solo el evento SENT > 30 días
        $this->artisan('telemetry:prune-sent', ['--days' => 30])
            ->expectsOutputToContain('Se depuraron 1 evento(s)')
            ->assertSuccessful();

        $this->assertDatabaseMissing('outbox_telemetry_events', ['id' => $oldSent->id]);
        $this->assertDatabaseHas('outbox_telemetry_events', ['id' => $recentSent->id]);
        $this->assertDatabaseHas('outbox_telemetry_events', ['id' => $oldPending->id]);
        $this->assertDatabaseHas('outbox_telemetry_events', ['id' => $oldFailed->id]);
    }

    public function test_rechaza_umbral_menor_a_un_dia(): void
    {
        $this->artisan('telemetry:prune-sent', ['--days' => 0])
            ->expectsOutputToContain('mayor o igual a 1')
            ->assertFailed();
    }
}
