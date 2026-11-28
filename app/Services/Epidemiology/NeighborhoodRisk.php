<?php

declare(strict_types=1);

namespace App\Services\Epidemiology;

use App\Enums\RiskLevel;
use Carbon\CarbonImmutable;

/**
 * CEN-59: fotografía agregada y anonimizada del riesgo de un barrio
 * (sin datos personales, Ley N° 25.326).
 */
final readonly class NeighborhoodRisk
{
    public function __construct(
        public int $id,
        public string $name,
        public RiskLevel $level,
        public ?float $score,
        public ?CarbonImmutable $updatedAt,
        public int $febrile7d,
        public int $total7d,
    ) {}

    /** Probabilidad predicha en formato local (84,2 %). */
    public function scorePercent(): ?string
    {
        if ($this->score === null) {
            return null;
        }

        $pct = $this->score <= 1 ? $this->score * 100 : $this->score;

        return number_format($pct, 1, ',', '.').' %';
    }
}
