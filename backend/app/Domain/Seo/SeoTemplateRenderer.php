<?php

declare(strict_types=1);

namespace App\Domain\Seo;

use App\Domain\Shared\Text;

/**
 * Plantillas de título y descripción con variables (§3.5.2): `%%title%%`, `%%sitename%%`, `%%sep%%`, `%%excerpt%%`, `%%zone%%`,
 * `%%ally_name%%`, `%%ally_type%%`, `%%cuisine%%`, `%%price_from%%`, `%%occasion%%`, `%%page%%`, `%%currentyear%%`.
 *
 * Reglas: una variable desconocida o vacía se omite; los separadores (`%%sep%%`) repetidos o en los extremos se colapsan; se
 * limpian espacios dobles, espacios antes de puntuación y puntos dobles; la primera letra va en mayúscula.
 */
final class SeoTemplateRenderer
{
    public const VARIABLES = [
        'title', 'sitename', 'sep', 'excerpt', 'zone', 'ally_name', 'ally_type', 'cuisine', 'price_from', 'occasion', 'page', 'currentyear',
    ];

    /** Marca interna del separador (un carácter que no aparece en textos reales). */
    private const SEP_MARK = "\u{241E}";

    /** @param  array<string, string>  $vars */
    public static function render(string $template, array $vars, string $separator): string
    {
        $text = (string) preg_replace_callback(
            '/%%([a-zA-Z_]+)%%/',
            static function (array $match) use ($vars): string {
                $name = strtolower($match[1]);

                return $name === 'sep' ? self::SEP_MARK : Text::trim($vars[$name] ?? '');
            },
            $template,
        );

        $parts = array_values(array_filter(
            array_map(self::tidy(...), explode(self::SEP_MARK, $text)),
            static fn (string $part): bool => $part !== '',
        ));
        $separator = Text::trim($separator) === '' ? '·' : Text::trim($separator);

        return self::capitalize(implode(" {$separator} ", $parts));
    }

    private static function tidy(string $text): string
    {
        $text = (string) preg_replace('/\s+/u', ' ', $text);
        $text = (string) preg_replace('/\s+([,.;:!?])/u', '$1', $text);
        $text = (string) preg_replace('/(?<!\.)\.\.(?!\.)/u', '.', $text);
        $text = (string) preg_replace('/[,;:]+(?=[.,;:])/u', '', $text);

        // Sin separadores ni puntuación colgando en los extremos (cuando una variable quedó vacía).
        return (string) preg_replace('/^[\s,;:·|–—\-]+|[\s,;:·|–—\-]+$/u', '', Text::trim($text));
    }

    private static function capitalize(string $text): string
    {
        return $text === '' ? '' : mb_strtoupper(mb_substr($text, 0, 1)).mb_substr($text, 1);
    }
}
