<?php

declare(strict_types=1);

namespace App\Application\UseCases\Cms;

use App\Application\Actor;
use App\Domain\Cms\BlockKind;

/** `POST /admin/cms/blocks` (sin `id`) y `PUT /admin/cms/blocks/{id}`: nombre, tipo, componentes de Puck y miniatura. */
final readonly class SaveBlockInput
{
    public function __construct(
        public Actor $actor,
        public ?string $id,
        public string $name,
        public BlockKind $kind,
        public mixed $content,
        public ?string $thumbnailMediaId = null,
    ) {}
}
