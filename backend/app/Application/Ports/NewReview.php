<?php

declare(strict_types=1);

namespace App\Application\Ports;

/** Datos de una reseña nueva. */
final readonly class NewReview
{
    /**
     * @param  int  $rating  Calificación entera de 1 a 5 (ya validada con `ReviewPolicy::parseRating`).
     */
    public function __construct(
        public string $bookingId,
        public string $allyId,
        public string $reviewerId,
        public int $rating,
        public ?string $comment,
    ) {}
}
