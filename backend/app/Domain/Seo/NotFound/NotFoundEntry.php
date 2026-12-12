<?php

declare(strict_types=1);

namespace App\Domain\Seo\NotFound;

use App\Domain\Shared\Locale;
use DateTimeImmutable;

/** Una ruta que respondió 404 en el front (tabla `not_found_log`): cuántas veces, desde dónde y qué se hizo con ella. */
final readonly class NotFoundEntry
{
    public function __construct(
        public int $id,
        public string $path,
        public ?Locale $locale,
        public ?string $referrerHost,
        public int $hits,
        public DateTimeImmutable $firstSeenAt,
        public DateTimeImmutable $lastSeenAt,
        public NotFoundStatus $status,
        public ?string $redirectId,
    ) {}
}
