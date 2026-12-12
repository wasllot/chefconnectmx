<?php

declare(strict_types=1);

namespace App\Domain\Pricing;

use App\Domain\Shared\Money;
use JsonSerializable;

/** Escalón de precio por persona según el número de invitados (RF-05). */
final readonly class PriceTier implements JsonSerializable
{
    public function __construct(
        public int $minGuests,
        public int $maxGuests,
        public Money $pricePerPerson,
    ) {}

    /**
     * @return array{minGuests: int, maxGuests: int, pricePerPerson: int}
     */
    public function jsonSerialize(): array
    {
        return [
            'minGuests' => $this->minGuests,
            'maxGuests' => $this->maxGuests,
            'pricePerPerson' => $this->pricePerPerson->cents,
        ];
    }
}
