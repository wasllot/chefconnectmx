<?php

declare(strict_types=1);

namespace App\Application\UseCases\Disputes;

use App\Application\ReadModels\Panels\Page;
use App\Application\ReadModels\Risk\DisputeRow;
use App\Application\ReadModels\Risk\DisputeSummary;

/** La tabla de contracargos con sus tarjetas de resumen. */
final readonly class DisputeList
{
    /**
     * @param  Page<DisputeRow>  $page
     */
    public function __construct(
        public Page $page,
        public DisputeSummary $summary,
    ) {}
}
