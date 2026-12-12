<?php

declare(strict_types=1);

namespace App\Application\UseCases\Seo;

use App\Application\Actor;

/** `POST /admin/redirects/import` (multipart, parte `file`): el CSV completo. */
final readonly class ImportRedirectsInput
{
    public function __construct(
        public Actor $actor,
        public string $csv,
    ) {}
}
