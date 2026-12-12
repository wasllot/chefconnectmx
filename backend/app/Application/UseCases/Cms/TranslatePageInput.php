<?php

declare(strict_types=1);

namespace App\Application\UseCases\Cms;

use App\Application\Actor;
use App\Domain\Shared\Locale;

/** `POST /admin/cms/pages/{id}/translate`: idioma de la traducción. */
final readonly class TranslatePageInput
{
    public function __construct(
        public Actor $actor,
        public string $pageId,
        public Locale $targetLocale,
    ) {}
}
