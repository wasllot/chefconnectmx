<?php

declare(strict_types=1);

namespace App\Application\UseCases\Cms;

use App\Application\Actor;
use App\Domain\Cms\GlobalKey;
use App\Domain\Shared\Locale;

/** `POST /admin/cms/globals/{key}/publish`: qué global y en qué idioma. */
final readonly class GlobalActionInput
{
    public function __construct(
        public Actor $actor,
        public GlobalKey $key,
        public Locale $locale,
    ) {}
}
