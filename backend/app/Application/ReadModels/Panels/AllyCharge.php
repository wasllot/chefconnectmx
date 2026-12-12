<?php

declare(strict_types=1);

namespace App\Application\ReadModels\Panels;

use App\Domain\Shared\Money;
use DateTimeImmutable;

/** Cargo al aliado por cancelar (comisión de la pasarela), a descontar de una liquidación. */
final readonly class AllyCharge
{
    public function __construct(
        public string $refundId,
        public string $folio,
        public Money $amount,
        public DateTimeImmutable $createdAt,
        /** Ya se descontó en una liquidación. */
        public bool $settled,
    ) {}
}
