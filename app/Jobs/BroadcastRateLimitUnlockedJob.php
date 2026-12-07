<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Events\RateLimitUnlocked;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Job diferido al vencimiento de Retry-After que dispara la notificación
 * WebSocket de desbloqueo hacia la pantalla de error 429.
 */
class BroadcastRateLimitUnlockedJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public function __construct(
        public readonly string $channelId,
        public readonly string $redirectUrl,
    ) {}

    public function handle(): void
    {
        RateLimitUnlocked::dispatch($this->channelId, $this->redirectUrl);
    }
}
