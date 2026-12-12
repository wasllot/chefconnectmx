<?php

declare(strict_types=1);

namespace App\Application\ReadModels\Panels;

use DateTimeImmutable;

/** Fila de la tabla de reseñas (visibles y ocultas). */
final readonly class AdminReviewRow
{
    public function __construct(
        public string $id,
        public string $bookingId,
        public string $folio,
        public string $allyId,
        public string $allyName,
        public string $reviewerName,
        public int $rating,
        public ?string $comment,
        public bool $visible,
        public DateTimeImmutable $createdAt,
    ) {}
}
