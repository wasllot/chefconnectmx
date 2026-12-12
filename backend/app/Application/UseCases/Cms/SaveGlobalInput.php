<?php

declare(strict_types=1);

namespace App\Application\UseCases\Cms;

use App\Application\Actor;
use App\Domain\Cms\GlobalKey;
use App\Domain\Shared\Locale;

/** `PUT /admin/cms/globals/{key}`: el borrador de un global (objeto) en un idioma. */
final readonly class SaveGlobalInput
{
    public function __construct(
        public Actor $actor,
        public GlobalKey $key,
        public Locale $locale,
        public mixed $content,
    ) {}
}
