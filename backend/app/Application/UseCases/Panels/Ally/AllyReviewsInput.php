<?php

declare(strict_types=1);

namespace App\Application\UseCases\Panels\Ally;

use App\Application\Actor;
use App\Application\ReadModels\Panels\PageRequest;

final readonly class AllyReviewsInput
{
    public function __construct(
        public Actor $actor,
        public ?string $allyId = null,
        /** Solo las reseñas con esas estrellas (1…5). */
        public ?int $rating = null,
        public PageRequest $page = new PageRequest,
    ) {}
}
