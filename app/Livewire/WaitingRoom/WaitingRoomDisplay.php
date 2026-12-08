<?php

declare(strict_types=1);

namespace App\Livewire\WaitingRoom;

use App\Enums\TriagePriority;
use App\Enums\TriageStatus;
use App\Livewire\Triage\PrintTicket;
use App\Models\Triage;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Pantalla pública de sala de espera para televisor/monitor del CAPS.
 *
 * Cumplimiento estricto Ley N° 25.326: nunca consulta ni expone datos de la tabla
 * `patients` (ni nombres, ni iniciales, ni DNI, ni síntomas). Solo muestra número
 * de ticket (`TR-XXXXX`), orden en fila, nivel MTS, estado y espera estimada.
 */
class WaitingRoomDisplay extends Component
{
    public const DEFAULT_CONSULTATION_MINUTES = 10;

    public const MIN_CONSULTATION_MINUTES = 8;

    public const MAX_CONSULTATION_MINUTES = 20;

    public const AVG_DURATION_CACHE_KEY = 'centinela.waiting_room.avg_consultation_minutes';

    #[On('realtime-waiting-room')]
    public function refreshDisplay(): void
    {
        unset(
            $this->calledItems,
            $this->waitingItems,
            $this->inConsultationCount,
            $this->averageConsultationMinutes,
        );
    }

    /**
     * Turnos llamados actualmente a consultorio (destacados en pantalla).
     *
     * @return Collection<int, array{id: int, ticket: string, priority: TriagePriority, called_at: string}>
     */
    #[Computed]
    public function calledItems(): Collection
    {
        $timezone = (string) config('centinela.timezone', 'America/Argentina/Cordoba');

        return Triage::query()
            ->select(['id', 'final_priority', 'target_wait_minutes', 'status', 'created_at', 'updated_at'])
            ->where('status', TriageStatus::CALLED->value)
            ->orderByDesc('updated_at')
            ->orderBy('id')
            ->get()
            ->map(static function (Triage $triage) use ($timezone): array {
                return [
                    'id' => $triage->id,
                    'ticket' => PrintTicket::ticketNumber($triage->id),
                    'priority' => $triage->final_priority,
                    'called_at' => ($triage->updated_at ?? $triage->created_at)?->copy()->setTimezone($timezone)->format('H:i') ?? '—',
                ];
            });
    }

    /**
     * Cantidad de consultas actualmente en curso en el CAPS.
     */
    #[Computed]
    public function inConsultationCount(): int
    {
        return Triage::query()
            ->where('status', TriageStatus::IN_CONSULTATION->value)
            ->count();
    }

    /**
     * Duración promedio (en minutos) de consultas cerradas en los últimos 7 días,
     * acotada entre 8 y 20 min para mantener estimaciones realistas en sala de espera.
     */
    #[Computed]
    public function averageConsultationMinutes(): int
    {
        return (int) Cache::remember(self::AVG_DURATION_CACHE_KEY, 60, static function (): int {
            $since = Carbon::now()->subDays(7);

            $average = DB::table('consultations')
                ->whereNotNull('started_at')
                ->whereNotNull('completed_at')
                ->where('completed_at', '>=', $since)
                ->selectRaw('AVG(EXTRACT(EPOCH FROM (completed_at - started_at)) / 60.0) as avg_minutes')
                ->value('avg_minutes');

            if ($average === null || ! is_numeric($average) || (float) $average <= 0.0) {
                return self::DEFAULT_CONSULTATION_MINUTES;
            }

            return (int) max(
                self::MIN_CONSULTATION_MINUTES,
                min(self::MAX_CONSULTATION_MINUTES, round((float) $average)),
            );
        });
    }

    /**
     * Cola ordenada de próximos turnos en espera con estimación dinámica de tiempo restante.
     *
     * @return Collection<int, array{id: int, position: int, ticket: string, priority: TriagePriority, estimated_minutes: int, estimated_label: string}>
     */
    #[Computed]
    public function waitingItems(): Collection
    {
        $avgMinutes = $this->averageConsultationMinutes;
        $hasBusySlot = $this->inConsultationCount > 0 || $this->calledItems->isNotEmpty();

        return Triage::query()
            ->select(['id', 'final_priority', 'target_wait_minutes', 'status', 'created_at', 'updated_at'])
            ->where('status', TriageStatus::PENDING_CONSULTATION->value)
            ->orderedByPriority()
            ->get()
            ->values()
            ->map(function (Triage $triage, int $index) use ($avgMinutes, $hasBusySlot): array {
                $position = $index + 1;
                [$estimatedMinutes, $estimatedLabel] = $this->estimateWait(
                    $triage->final_priority,
                    $index,
                    $avgMinutes,
                    $hasBusySlot,
                );

                return [
                    'id' => $triage->id,
                    'position' => $position,
                    'ticket' => PrintTicket::ticketNumber($triage->id),
                    'priority' => $triage->final_priority,
                    'estimated_minutes' => $estimatedMinutes,
                    'estimated_label' => $estimatedLabel,
                ];
            });
    }

    /**
     * @return array{0: int, 1: string}
     */
    private function estimateWait(
        TriagePriority $priority,
        int $aheadCount,
        int $avgConsultationMinutes,
        bool $hasBusySlot,
    ): array {
        if ($priority === TriagePriority::RED) {
            return [0, 'Atención inmediata'];
        }

        if ($priority === TriagePriority::ORANGE && $aheadCount === 0) {
            return [5, 'En breve (< 10 min)'];
        }

        $busyOffset = $hasBusySlot ? intdiv($avgConsultationMinutes, 2) : 0;
        $rawMinutes = ($aheadCount * $avgConsultationMinutes) + $busyOffset;

        if ($rawMinutes <= 0) {
            return [5, 'Próximo en ser llamado'];
        }

        $rounded = max(5, (int) (round($rawMinutes / 5) * 5));

        return [$rounded, self::formatEstimatedDuration($rounded)];
    }

    public static function formatEstimatedDuration(int $minutes): string
    {
        if ($minutes < 60) {
            return "~{$minutes} min";
        }

        $hours = intdiv($minutes, 60);
        $remainingMinutes = $minutes % 60;

        if ($remainingMinutes === 0) {
            return "~{$hours} h";
        }

        return "~{$hours} h {$remainingMinutes} min";
    }

    public function render(): View
    {
        $timezone = (string) config('centinela.timezone', 'America/Argentina/Cordoba');

        return view('livewire.waiting-room.waiting-room-display', [
            'currentTime' => now()->setTimezone($timezone)->format('H:i'),
        ]);
    }
}
