<?php

declare(strict_types=1);

namespace App\Application\ReadModels;

use App\Domain\Ally\AllyType;
use App\Domain\Shared\Locale;

/** El aliado de una reserva (`BookingView::$ally`). `userId` es la cuenta del aliado; `id` es el perfil. */
final readonly class BookingAlly
{
    public function __construct(
        public string $id,
        public string $userId,
        public string $displayName,
        public string $slug,
        public AllyType $type,
        public string $email,
        public Locale $locale,
    ) {}
}
