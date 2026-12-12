<?php

declare(strict_types=1);

namespace App\Application\UseCases\Reviews;

use App\Application\Actor;

/** Reseña de una reserva concluida (`SubmitReviewInput` del TS). */
final readonly class SubmitReviewInput
{
    /**
     * @param  int|float  $rating  De 1 a 5, entero (un decimal se rechaza con `invalid_rating`).
     */
    public function __construct(
        public string $bookingId,
        public Actor $actor,
        public int|float $rating,
        public ?string $comment,
    ) {}
}
