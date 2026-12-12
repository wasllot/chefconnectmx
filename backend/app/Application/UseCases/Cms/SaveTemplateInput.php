<?php

declare(strict_types=1);

namespace App\Application\UseCases\Cms;

use App\Application\Actor;
use App\Domain\Shared\Locale;

/** `POST /admin/cms/templates` (sin `id`) y `PUT /admin/cms/templates/{id}`: plantilla de página con su sobre de contenido. */
final readonly class SaveTemplateInput
{
    public function __construct(
        public Actor $actor,
        public ?string $id,
        public string $name,
        public string $description,
        public ?Locale $locale,
        public mixed $content,
        public ?string $thumbnailMediaId = null,
    ) {}
}
