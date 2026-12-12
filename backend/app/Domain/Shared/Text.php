<?php

declare(strict_types=1);

namespace App\Domain\Shared;

/**
 * Utilidades de texto con la misma semántica que JavaScript (`String.prototype.trim` y `\s`).
 *
 * El `trim()` de PHP solo conoce el espacio ASCII; JavaScript además recorta espacios Unicode
 * (NBSP, U+2000–U+200A, U+3000, BOM…). Las reglas de negocio portadas dependen de esa diferencia
 * (conteo de palabras de la biografía, texto vacío de una traducción, nombre público de la reseña).
 */
final class Text
{
    /** Contenido de una clase de caracteres PCRE equivalente a `\s` de JavaScript. */
    private const WHITESPACE = '\t\n\x{0B}\f\r \x{00A0}\x{1680}\x{2000}-\x{200A}\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}\x{FEFF}';

    /** Recorta los espacios (como `String.prototype.trim`). */
    public static function trim(string $value): string
    {
        $trimmed = preg_replace('/^['.self::WHITESPACE.']+|['.self::WHITESPACE.']+$/u', '', $value);

        return $trimmed ?? trim($value);
    }

    /** Quita todos los espacios en blanco (`value.replace(/\s/g, '')`). */
    public static function removeWhitespace(string $value): string
    {
        $clean = preg_replace('/['.self::WHITESPACE.']+/u', '', $value);

        return $clean ?? $value;
    }

    /**
     * Palabras separadas por espacios en blanco, sin vacíos (`text.trim().split(/\s+/).filter(Boolean)`).
     *
     * @return list<string>
     */
    public static function words(string $value): array
    {
        $words = preg_split('/['.self::WHITESPACE.']+/u', self::trim($value), -1, PREG_SPLIT_NO_EMPTY);

        return $words === false ? [] : $words;
    }
}
