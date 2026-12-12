<?php

declare(strict_types=1);

namespace App\Domain\Cms;

/** Un problema del contenido: dónde (`puck.content[2].props.href`), qué regla (`unsafe_url`) y el mensaje en español. */
final readonly class ContentIssue
{
    public function __construct(
        public string $path,
        public string $rule,
        public string $message,
    ) {}
}
