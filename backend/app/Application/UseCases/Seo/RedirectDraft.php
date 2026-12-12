<?php

declare(strict_types=1);

namespace App\Application\UseCases\Seo;

use App\Domain\Seo\Redirects\RedirectMatchType;

/** Datos de una redirección tal como los escribe el editor (antes de normalizar y validar). */
final readonly class RedirectDraft
{
    public function __construct(
        public string $source,
        public string $target,
        public int $statusCode = 301,
        public RedirectMatchType $matchType = RedirectMatchType::Exact,
        public bool $preserveQuery = true,
        public bool $isActive = true,
        public ?string $note = null,
    ) {}
}
