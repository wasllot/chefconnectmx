<?php

declare(strict_types=1);

namespace App\Domain\Seo;

/** Tipo de tarjeta de X/Twitter. */
enum TwitterCard: string
{
    case Summary = 'summary';
    case SummaryLargeImage = 'summary_large_image';
}
