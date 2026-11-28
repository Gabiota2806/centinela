<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * CEN-59: nivel de riesgo epidemiológico barrial predicho por el Hub analítico.
 *
 * Valores canónicos de `neighborhoods.risk_level` (docs/specs/00_contracts.md §2):
 * `low`, `moderate`, `high`; `normal` (y valores heredados) se muestran como `low`.
 * Los colores replican la paleta del mapa (resources/js/choropleth.js) y no
 * colisionan con los 5 colores MTS.
 */
enum RiskLevel: string
{
    case HIGH = 'high';
    case MODERATE = 'moderate';
    case LOW = 'low';

    /**
     * Normaliza valores del Hub o heredados del seeder ('alto', 'normal', ...).
     */
    public static function fromRaw(?string $raw): self
    {
        $value = mb_strtolower(trim((string) $raw));

        return match (true) {
            in_array($value, ['high', 'alto', 'alta', 'critical', 'critico', 'crítico'], true) => self::HIGH,
            in_array($value, ['moderate', 'mid', 'medium', 'moderado', 'moderada', 'medio', 'media'], true) => self::MODERATE,
            default => self::LOW,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::HIGH => 'Riesgo Alto',
            self::MODERATE => 'Riesgo Moderado',
            self::LOW => 'Riesgo Bajo',
        };
    }

    /** Orden de severidad para el ranking (mayor primero). */
    public function weight(): int
    {
        return match ($this) {
            self::HIGH => 3,
            self::MODERATE => 2,
            self::LOW => 1,
        };
    }

    /** Badge con la misma paleta que la leyenda del mapa. */
    public function badgeClasses(): string
    {
        return match ($this) {
            self::HIGH => 'bg-red-100 text-red-800 border-red-200',
            self::MODERATE => 'bg-amber-100 text-amber-800 border-amber-200',
            self::LOW => 'bg-brand-50 text-brand-petroleo border-line',
        };
    }

    /** Punto de color de la leyenda coroplética. */
    public function dotClasses(): string
    {
        return match ($this) {
            self::HIGH => 'bg-risk-high border-danger',
            self::MODERATE => 'bg-risk-mid border-warn',
            self::LOW => 'bg-risk-low border-ok',
        };
    }
}
