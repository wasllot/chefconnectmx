<?php

declare(strict_types=1);

namespace App\Application\UseCases\Cms;

use App\Application\Actor;

/** `POST /admin/cms/pages/{id}/restore`: la versión a recuperar. */
final readonly class RestoreVersionInput
{
    public function __construct(
        public Actor $actor,
        public string $pageId,
        public int $versionNo,
    ) {}
}
