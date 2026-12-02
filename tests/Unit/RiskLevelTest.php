<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\RiskLevel;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * CEN-59: normalización de neighborhoods.risk_level (docs/specs/00_contracts.md §2).
 */
class RiskLevelTest extends TestCase
{
    /**
     * @return array<string, array{0: ?string, 1: RiskLevel}>
     */
    public static function valores(): array
    {
        return [
            'high canónico' => ['high', RiskLevel::HIGH],
            'alto heredado del seeder' => ['alto', RiskLevel::HIGH],
            'mayúsculas y espacios' => ['  HIGH ', RiskLevel::HIGH],
            'moderate canónico' => ['moderate', RiskLevel::MODERATE],
            'moderado' => ['moderado', RiskLevel::MODERATE],
            'low canónico' => ['low', RiskLevel::LOW],
            'normal se muestra como low' => ['normal', RiskLevel::LOW],
            'nulo' => [null, RiskLevel::LOW],
            'desconocido' => ['xyz', RiskLevel::LOW],
        ];
    }

    #[DataProvider('valores')]
    public function test_normaliza_el_nivel_de_riesgo(?string $raw, RiskLevel $esperado): void
    {
        $this->assertSame($esperado, RiskLevel::fromRaw($raw));
    }

    public function test_ordena_por_severidad_y_no_usa_colores_mts(): void
    {
        $this->assertGreaterThan(RiskLevel::MODERATE->weight(), RiskLevel::HIGH->weight());
        $this->assertGreaterThan(RiskLevel::LOW->weight(), RiskLevel::MODERATE->weight());

        foreach (RiskLevel::cases() as $level) {
            $this->assertStringNotContainsString('mts-', $level->badgeClasses().$level->dotClasses());
        }
    }
}
