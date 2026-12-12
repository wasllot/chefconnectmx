<?php

declare(strict_types=1);

namespace App\Application\UseCases\Seo;

use App\Domain\Seo\SeoEntityType;
use App\Domain\Shared\Locale;

/** `GET /admin/seo/keyphrase/check`: la frase clave, el idioma y la entidad que se está editando (para excluirla). */
final readonly class CheckKeyphraseInput
{
    public function __construct(
        public string $keyphrase,
        public Locale $locale,
        public ?SeoEntityType $excludeEntityType = null,
        public ?string $excludeEntityId = null,
    ) {}
}
