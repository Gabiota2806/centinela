<?php

declare(strict_types=1);

namespace App\Events;

use App\Livewire\Triage\PrintTicket;
use App\Models\Triage;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Evento en tiempo real (Reverb) ante cambios en la cola clínica del CAPS.
 * Transmite únicamente metadatos operativos opacos (cero PII según Ley N° 25.326).
 */
class ClinicalQueueUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(
        public readonly int $triageId,
        public readonly string $ticketNumber,
        public readonly string $priority,
        public readonly string $status,
        public readonly string $action = 'updated',
    ) {}

    public static function fromTriage(Triage $triage, string $action = 'updated'): self
    {
        return new self(
            triageId: $triage->id,
            ticketNumber: PrintTicket::ticketNumber($triage->id),
            priority: $triage->final_priority->value,
            status: $triage->status->value,
            action: $action,
        );
    }

    /**
     * @return list<Channel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('caps.clinical-queue'),
            new Channel('caps.waiting-room'),
        ];
    }

    public function broadcastAs(): string
    {
        return 'clinical-queue.updated';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'triage_id' => $this->triageId,
            'ticket_number' => $this->ticketNumber,
            'priority' => $this->priority,
            'status' => $this->status,
            'action' => $this->action,
            'updated_at' => now()->toIso8601String(),
        ];
    }
}
