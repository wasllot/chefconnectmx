<?php

declare(strict_types=1);

namespace App\Application\UseCases\Cms;

use App\Application\Actor;
use App\Domain\Shared\Locale;

/** `POST /admin/cms/pages/{id}/duplicate`: ruta de la copia y, opcional, otro idioma. */
final readonly class DuplicatePageInput
{
    public function __construct(
        public Actor $actor,
        public string $pageId,
        public string $path,
        public ?Locale $locale = null,
    ) {}
}
