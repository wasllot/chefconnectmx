<?php

declare(strict_types=1);

namespace App\Application\ReadModels;

use DateTimeImmutable;

/** Reseña en la lista de moderación del administrador (incluye las ocultas). */
final readonly class ReviewRow
{
    public function __construct(
        public string $id,
        public string $allyName,
        public string $reviewerName,
        public int $rating,
        public ?string $comment,
        public bool $visible,
        public DateTimeImmutable $createdAt,
    ) {}
}
