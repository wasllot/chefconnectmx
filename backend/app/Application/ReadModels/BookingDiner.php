<?php

declare(strict_types=1);

namespace App\Application\ReadModels;

use App\Domain\Shared\Locale;

/** El comensal de una reserva (`BookingView::$diner`). */
final readonly class BookingDiner
{
    public function __construct(
        public string $id,
        public string $fullName,
        public string $email,
        public string $phone,
        public Locale $locale,
    ) {}
}
