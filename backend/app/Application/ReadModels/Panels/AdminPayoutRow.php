<?php

declare(strict_types=1);

namespace App\Application\ReadModels\Panels;

use App\Domain\Shared\Money;
use DateTimeImmutable;

/** Fila de la tabla de liquidaciones registradas. */
final readonly class AdminPayoutRow
{
    /**
     * @param  list<string>  $folios
     */
    public function __construct(
        public string $id,
        public string $allyId,
        public string $allyName,
        public Money $amount,
        public DateTimeImmutable $paidAt,
        public string $transferReference,
        public array $folios,
        public ?string $registeredByName,
        public DateTimeImmutable $createdAt,
    ) {}
}
