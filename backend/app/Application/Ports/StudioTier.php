<?php

declare(strict_types=1);

namespace App\Application\Ports;

/**
 * Escalón de precio tal como lo capta el panel del aliado: el precio va en centavos enteros (`priceCents`), igual que viaja
 * en la API. Se convierte a `Domain\Pricing\PriceTier` (con `Money`) para validar y cotizar.
 */
final readonly class StudioTier
{
    public function __construct(
        public int $minGuests,
        public int $maxGuests,
        public int $priceCents,
    ) {}
}
