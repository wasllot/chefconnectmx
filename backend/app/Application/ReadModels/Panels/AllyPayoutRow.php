<?php

declare(strict_types=1);

namespace App\Application\ReadModels\Panels;

use App\Domain\Shared\Money;
use DateTimeImmutable;

/** Una liquidación recibida por el aliado. */
final readonly class AllyPayoutRow
{
    /**
     * @param  list<string>  $folios
     */
    public function __construct(
        public string $id,
        public Money $amount,
        public DateTimeImmutable $paidAt,
        public string $transferReference,
        public array $folios,
    ) {}
}
