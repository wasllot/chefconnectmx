<?php

declare(strict_types=1);

namespace App\Application\ReadModels;

use App\Domain\Shared\Money;

/** Pagos pendientes de un aliado, agrupados para preparar una sola transferencia. `clabe` va en claro (el lector la descifra). */
final readonly class DuePayoutGroup
{
    /**
     * @param  Money  $pendingCharges  Cargos pendientes de cobrar al aliado (comisión de pasarela por cancelar), que se descuentan al liquidar.
     * @param  list<DuePayoutBooking>  $bookings
     */
    public function __construct(
        public string $allyId,
        public string $allyName,
        public ?string $clabe,
        public Money $gross,
        public Money $pendingCharges,
        public array $bookings,
    ) {}
}
