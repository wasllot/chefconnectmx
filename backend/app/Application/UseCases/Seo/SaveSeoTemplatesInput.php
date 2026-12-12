<?php

declare(strict_types=1);

namespace App\Application\UseCases\Seo;

use App\Application\Actor;

/**
 * `PUT /admin/seo/templates` (solo administrador): las plantillas a cambiar, cada una con `entityType`, `locale`, `titleTpl`,
 * `descriptionTpl` y opcionales `ogTitleTpl`, `ogDescriptionTpl`, `robotsDefault: { index, follow }`, `schemaType`.
 */
final readonly class SaveSeoTemplatesInput
{
    /** @param  list<array<string, mixed>>  $templates */
    public function __construct(
        public Actor $actor,
        public array $templates,
    ) {}
}
