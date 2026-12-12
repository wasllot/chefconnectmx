<?php

declare(strict_types=1);

namespace App\Application\UseCases\Reviews;

use App\Application\Actor;

/** Ocultar o volver a mostrar una reseña (entrada de `ModerateReview` en el TS). */
final readonly class ModerateReviewInput
{
    public function __construct(
        public string $reviewId,
        public bool $visible,
        public Actor $actor,
    ) {}
}
