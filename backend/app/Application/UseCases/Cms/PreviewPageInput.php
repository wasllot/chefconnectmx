<?php

declare(strict_types=1);

namespace App\Application\UseCases\Cms;

/** `GET /cms/pages/preview?token=…`. */
final readonly class PreviewPageInput
{
    public function __construct(
        public string $token,
    ) {}
}
