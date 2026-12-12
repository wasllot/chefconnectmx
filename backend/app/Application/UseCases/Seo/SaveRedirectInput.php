<?php

declare(strict_types=1);

namespace App\Application\UseCases\Seo;

use App\Application\Actor;

/** `POST /admin/redirects`. */
final readonly class SaveRedirectInput
{
    public function __construct(
        public Actor $actor,
        public RedirectDraft $draft,
    ) {}
}
