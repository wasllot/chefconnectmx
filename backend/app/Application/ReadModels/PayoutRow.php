<?php

declare(strict_types=1);

namespace App\Application\ReadModels;

use App\Domain\Shared\Money;
use DateTimeImmutable;

/** Pago ya registrado a un aliado (historial y exportación contable). */
final readonly class PayoutRow
{
    /**
     * @param  list<string>  $folios  Folios de las reservas que cubre.
     */
    public function __construct(
        public string $id,
        public string $allyName,
        public Money $amount,
        public DateTimeImmutable $paidAt,
        public string $transferReference,
        public array $folios,
    ) {}
}
