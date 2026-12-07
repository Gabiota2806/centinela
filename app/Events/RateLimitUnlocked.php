<?php

declare(strict_types=1);

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Notifica por WebSocket (Laravel Reverb) que expiró el bloqueo temporal (HTTP 429)
 * sobre un canal opaco HMAC-SHA256 sin exponer direcciones IP ni PII.
 */
class RateLimitUnlocked implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly string $channelId,
        public readonly string $redirectUrl,
    ) {}

    /**
     * @return list<Channel>
     */
    public function broadcastOn(): array
    {
        return [
            new Channel("rate-limit.{$this->channelId}"),
        ];
    }

    public function broadcastAs(): string
    {
        return 'rate-limit.unlocked';
    }

    /**
     * @return array{
     *     unlocked: bool,
     *     remaining_seconds: int,
     *     redirect_url: string,
     *     unlocked_at: string
     * }
     */
    public function broadcastWith(): array
    {
        return [
            'unlocked' => true,
            'remaining_seconds' => 0,
            'redirect_url' => $this->redirectUrl,
            'unlocked_at' => now()->toIso8601String(),
        ];
    }
}
