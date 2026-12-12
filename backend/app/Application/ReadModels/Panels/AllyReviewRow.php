<?php

declare(strict_types=1);

namespace App\Application\ReadModels\Panels;

use DateTimeImmutable;

/** Una reseña recibida por el aliado. `reviewerName` es el nombre completo: el caso de uso lo abrevia antes de mostrarlo. */
final readonly class AllyReviewRow
{
    public function __construct(
        public string $id,
        public string $folio,
        public string $reviewerName,
        public int $rating,
        public ?string $comment,
        public bool $visible,
        public DateTimeImmutable $createdAt,
    ) {}
}
