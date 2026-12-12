<?php

declare(strict_types=1);

namespace App\Application\UseCases\Seo;

use App\Application\Actor;
use App\Domain\Seo\Redirects\RedirectMatchType;

/** `PATCH /admin/redirects/{id}`: los campos `null` no cambian (para borrar la nota, manda `""`). */
final readonly class UpdateRedirectInput
{
    public function __construct(
        public Actor $actor,
        public string $id,
        public ?string $source = null,
        public ?string $target = null,
        public ?int $statusCode = null,
        public ?RedirectMatchType $matchType = null,
        public ?bool $preserveQuery = null,
        public ?bool $isActive = null,
        public ?string $note = null,
    ) {}
}
