<?php

declare(strict_types=1);

namespace App\Domain\Pricing;

use App\Domain\Ally\AllyType;
use App\Domain\Shared\Money;

/**
 * Rango sugerido por ChefConnectMX para un tipo de aliado y de paquete.
 * Es solo una referencia: nunca impide publicar otro precio (RF-05).
 */
final readonly class PriceGuideline
{
    public function __construct(
        public AllyType $allyType,
        public string $packageKind,
        public Money $suggestedMin,
        public Money $suggestedMax,
    ) {}

    /** Compara un precio con la referencia (`compareWithGuideline` del TS). Informativo: no bloquea nada. */
    public function compare(Money $price): GuidelineVerdict
    {
        if ($price->compare($this->suggestedMin) < 0) {
            return GuidelineVerdict::Below;
        }
        if ($price->compare($this->suggestedMax) > 0) {
            return GuidelineVerdict::Above;
        }

        return GuidelineVerdict::Within;
    }
}
