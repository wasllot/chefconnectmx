<?php

declare(strict_types=1);

namespace App\Application\UseCases\Panels\Ally;

use App\Application\ReadModels\Panels\AllyReviewRow;
use App\Application\ReadModels\Panels\Page;
use App\Application\ReadModels\Panels\ReviewSummary;

/** Reseñas del aliado (con el autor abreviado) y su resumen. */
final readonly class AllyReviews
{
    /**
     * @param  Page<AllyReviewRow>  $page
     */
    public function __construct(
        public Page $page,
        public ReviewSummary $summary,
    ) {}
}
