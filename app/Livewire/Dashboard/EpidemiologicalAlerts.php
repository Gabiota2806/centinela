<?php

declare(strict_types=1);

namespace App\Livewire\Dashboard;

use App\Enums\RiskLevel;
use App\Services\Epidemiology\NeighborhoodRisk;
use App\Services\Epidemiology\NeighborhoodRiskSummary;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * CEN-59: alertas epidemiológicas y métricas del dashboard para la dirección
 * del CAPS: banners preventivos, métricas de 7 días, tendencia febril, ranking
 * de barrios por riesgo y resumen climático (docs/specs/geo/spec.md RF-GEO-10).
 *
 * Cada fila del ranking abre NeighborhoodDetailModal con el mismo evento que el
 * mapa (`open-neighborhood-detail`, docs/specs/00_contracts.md §6).
 */
class EpidemiologicalAlerts extends Component
{
    public function mount(): void
    {
        $this->authorize('view-epidemiology');
    }

    #[On('realtime-epidemiology')]
    public function refreshEpidemiology(): void
    {
        $this->authorize('view-epidemiology');
    }

    public function render(): View
    {
        $summary = app(NeighborhoodRiskSummary::class);

        // wire:poll re-renderiza el panel: el permiso se vuelve a verificar en cada refresco.
        $this->authorize('view-epidemiology');

        $ranking = $summary->ranking();
        $lastPrediction = $ranking->pluck('updatedAt')->filter()->max();

        return view('livewire.dashboard.epidemiological-alerts', [
            'alerts' => $summary->alerts(),
            'ranking' => $ranking,
            'trend' => $summary->febrileTrend(),
            'weather' => $summary->weather(),
            'rainfall' => $summary->rainfall(),
            'settings' => $summary->settings(),
            'metrics' => [
                'febrile' => $ranking->sum(fn (NeighborhoodRisk $n) => $n->febrile7d),
                'consultations' => $ranking->sum(fn (NeighborhoodRisk $n) => $n->total7d),
                'high' => $ranking->filter(fn (NeighborhoodRisk $n) => $n->level === RiskLevel::HIGH)->count(),
                'lastPrediction' => $lastPrediction?->timezone((string) config('centinela.timezone'))->format('d/m/Y H:i'),
            ],
        ]);
    }
}
