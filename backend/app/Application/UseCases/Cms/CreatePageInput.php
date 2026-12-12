<?php

declare(strict_types=1);

namespace App\Application\UseCases\Cms;

use App\Application\Actor;
use App\Domain\Cms\PageTemplate;
use App\Domain\Shared\Locale;

/**
 * `POST /admin/cms/pages`. `translationGroupId` une la página nueva con su traducción existente; `fromTemplateId` copia el
 * contenido de una plantilla de página.
 */
final readonly class CreatePageInput
{
    public function __construct(
        public Actor $actor,
        public Locale $locale,
        public string $path,
        public string $title,
        public PageTemplate $template,
        public ?string $translationGroupId = null,
        public ?string $fromTemplateId = null,
        public ?string $parentId = null,
    ) {}
}
