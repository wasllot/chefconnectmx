<?php

declare(strict_types=1);

namespace App\Application\UseCases\Studio;

use App\Domain\Shared\LocalizedText;
use App\Domain\Shared\Text;

/** Normalización de los textos que escribe el aliado (`text`, `localized` y `hasText` de `ally-studio.ts`). */
final class StudioText
{
    /** Máximo de idiomas que se guardan en el perfil. */
    private const MAX_LANGUAGES = 8;

    /** Texto recortado (como `String.prototype.trim`) y limitado a `$max` caracteres. */
    public static function text(?string $value, int $max): string
    {
        return mb_substr(Text::trim($value ?? ''), 0, $max);
    }

    /** Como `text`, pero un texto vacío es `null` (`text(...) || null` del TS). */
    public static function optional(?string $value, int $max): ?string
    {
        $text = self::text($value, $max);

        return $text === '' ? null : $text;
    }

    public static function localized(LocalizedText $value, int $max): LocalizedText
    {
        return new LocalizedText(self::text($value->es, $max), self::text($value->en, $max));
    }

    /** ¿Tiene texto en al menos un idioma? (después de `localized`, que ya recortó). */
    public static function hasText(LocalizedText $value): bool
    {
        return $value->es !== '' || $value->en !== '';
    }

    /**
     * Idiomas que habla el aliado: recortados, sin vacíos y como máximo 8.
     *
     * @param  list<string>  $languages
     * @return list<string>
     */
    public static function languages(array $languages): array
    {
        $clean = array_filter(
            array_map(static fn (string $language): string => Text::trim($language), $languages),
            static fn (string $language): bool => $language !== '',
        );

        return array_slice(array_values($clean), 0, self::MAX_LANGUAGES);
    }
}
