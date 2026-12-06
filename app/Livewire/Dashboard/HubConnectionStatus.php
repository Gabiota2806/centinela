<?php

declare(strict_types=1);

namespace App\Livewire\Dashboard;

use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Livewire\Component;
use Throwable;

/**
 * Indicador reactivo y no bloqueante del estado de enlace con el Hub Analítico.
 *
 * Consulta GET /health del Hub vía wire:init y wire:poll.60s con caché de 30 s
 * y timeout de 2 s, sin penalizar la carga inicial ni el modo Offline-First.
 */
class HubConnectionStatus extends Component
{
    public const CACHE_KEY = 'centinela.hub.health_status';

    public const CACHE_TTL_SECONDS = 30;

    public const HEALTH_TIMEOUT_SECONDS = 2;

    /** @var 'checking'|'online'|'offline' */
    public string $status = 'checking';

    public function checkStatus(): void
    {
        try {
            $resolved = Cache::remember(
                self::CACHE_KEY,
                self::CACHE_TTL_SECONDS,
                fn (): string => $this->probeHubHealth(),
            );
        } catch (Throwable) {
            $resolved = $this->probeHubHealth();
        }

        $this->status = in_array($resolved, ['online', 'offline'], true)
            ? $resolved
            : 'offline';
    }

    private function probeHubHealth(): string
    {
        $baseUrl = rtrim(
            (string) (config('centinela.hub.url') ?: config('analytics.hub_url', 'http://hub_analytics:8001')),
            '/',
        );

        if ($baseUrl === '') {
            return 'offline';
        }

        try {
            $response = Http::baseUrl($baseUrl)
                ->acceptJson()
                ->connectTimeout(self::HEALTH_TIMEOUT_SECONDS)
                ->timeout(self::HEALTH_TIMEOUT_SECONDS)
                ->get('/health');

            if ($response->successful() && $response->json('status') === 'ok') {
                return 'online';
            }
        } catch (Throwable) {
            return 'offline';
        }

        return 'offline';
    }

    public function render(): View
    {
        return view('livewire.dashboard.hub-connection-status');
    }
}
