<?php

declare(strict_types=1);

namespace App\Application\ReadModels;

use DateTimeImmutable;

/** Reseña pública de un aliado. */
final readonly class ReviewView
{
    /**
     * @param  int  $rating  De 1 a 5.
     * @param  string  $reviewerName  Nombre de pila e inicial del apellido (`ReviewPolicy::publicReviewerName`).
     */
    public function __construct(
        public int $rating,
        public ?string $comment,
        public string $reviewerName,
        public DateTimeImmutable $createdAt,
    ) {}
}
