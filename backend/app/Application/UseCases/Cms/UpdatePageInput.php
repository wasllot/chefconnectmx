<?php

declare(strict_types=1);

namespace App\Application\UseCases\Cms;

use App\Application\Actor;
use App\Domain\Cms\PageTemplate;

/**
 * `PATCH /admin/cms/pages/{id}`: los campos `null` no cambian. `parentId` solo cambia si `changeParent` (para poder quitarlo).
 */
final readonly class UpdatePageInput
{
    public function __construct(
        public Actor $actor,
        public string $pageId,
        public ?string $path = null,
        public ?string $title = null,
        public ?PageTemplate $template = null,
        public bool $changeParent = false,
        public ?string $parentId = null,
    ) {}
}
