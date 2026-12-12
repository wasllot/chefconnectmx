<?php

declare(strict_types=1);

namespace App\Application\UseCases\Cms;

use App\Application\Actor;

/** `POST /admin/cms/pages/{id}/preview-token`: minutos de vida (máximo 30) y, opcional, una versión concreta. */
final readonly class IssuePreviewTokenInput
{
    public function __construct(
        public Actor $actor,
        public string $pageId,
        public ?int $ttlMinutes = null,
        public ?int $versionNo = null,
    ) {}
}
