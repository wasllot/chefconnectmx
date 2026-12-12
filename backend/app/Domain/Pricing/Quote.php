<?php

declare(strict_types=1);

namespace App\Domain\Pricing;

use App\Domain\Shared\Money;

/**
 * Cotización calculada siempre en el servidor (`PriceTiers::quote()`). Instantánea de los montos de una reserva.
 */
final readonly class Quote
{
    public function __construct(
        public int $guests,
        public Money $pricePerPerson,
        /** Lo que paga el comensal: precio publicado × invitados. */
        public Money $total,
        /** Comisión de ChefConnectMX, descontada al aliado. */
        public Money $commission,
        /** Lo que recibe el aliado: total − comisión. */
        public Money $allyPayout,
    ) {}
}
