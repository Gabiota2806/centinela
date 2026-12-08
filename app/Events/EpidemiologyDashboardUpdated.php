<?php

declare(strict_types=1);

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Evento en tiempo real (Reverb) para refrescar el panel epidemiológico y el mapa
 * Leaflet cuando se cierra una consulta, se sincronizan riesgos o cambian umbrales.
 * Nunca incluye datos identificatorios (Ley N° 25.326).
 */
class EpidemiologyDashboardUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(
        public readonly string $source = 'consultation',
    ) {}

    /**
     * @return list<Channel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('caps.epidemiology'),
        ];
    }

    public function broadcastAs(): string
    {
        return 'epidemiology.updated';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'source' => $this->source,
            'updated_at' => now()->toIso8601String(),
        ];
    }
}
