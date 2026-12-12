<?php

declare(strict_types=1);

namespace App\Infrastructure\Translation;

use App\Application\Ports\TranslationService;
use App\Domain\Shared\Locale;

/** Sin clave de API no hay traducción asistida: el otro idioma se deja vacío y se muestra el que sí existe. */
final class NoTranslationService implements TranslationService
{
    public function translate(array $fields, Locale $from, Locale $to): array
    {
        return [];
    }
}
