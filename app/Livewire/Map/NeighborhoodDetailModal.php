<?php

declare(strict_types=1);

namespace App\Livewire\Map;

use App\Services\Epidemiology\NeighborhoodRisk;
use App\Services\Epidemiology\NeighborhoodRiskSummary;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * CEN-64: ventana informativa de un barrio, abierta con el evento
 * `open-neighborhood-detail` { neighborhoodId } desde el mapa Leaflet o el
 * ranking de alertas (docs/specs/00_contracts.md §6; geo/spec.md RF-GEO-12).
 *
 * Muestra solo agregados del barrio: consultas acumuladas, nivel de alerta,
 * clima reciente y recomendaciones operativas (Ley N° 25.326).
 */
class NeighborhoodDetailModal extends Component
{
    public ?int $neighborhoodId = null;

    public bool $show = false;

    // Una instancia por request: comparte los agregados ya calculados.
    private ?NeighborhoodRiskSummary $summary = null;

    public function mount(): void
    {
        $this->authorize('view-epidemiology');
    }

    #[On('open-neighborhood-detail')]
    public function open(int $neighborhoodId): void
    {
        $this->authorize('view-epidemiology');

        $this->neighborhoodId = $neighborhoodId;
        $this->show = true;
        unset($this->neighborhood);
    }

    public function close(): void
    {
        $this->reset('neighborhoodId', 'show');
        unset($this->neighborhood);
    }

    #[Computed]
    public function neighborhood(): ?NeighborhoodRisk
    {
        return $this->neighborhoodId === null ? null : $this->summary()->find($this->neighborhoodId);
    }

    public function render(): View
    {
        $neighborhood = $this->show ? $this->neighborhood : null;
        $summary = $this->summary();

        return view('livewire.map.neighborhood-detail-modal', [
            'detail' => $neighborhood,
            'trend' => $neighborhood ? $summary->febrileTrend($neighborhood->id) : [],
            'weather' => $neighborhood ? $summary->weather()->take(-3)->values() : collect(),
            'rainfall' => $neighborhood ? $summary->rainfall() : null,
            'recommendations' => $neighborhood ? $summary->recommendations($neighborhood) : [],
            'threshold' => $neighborhood ? $summary->settings()['febrile_alert_threshold'] : null,
        ]);
    }

    private function summary(): NeighborhoodRiskSummary
    {
        return $this->summary ??= app(NeighborhoodRiskSummary::class);
    }
}
