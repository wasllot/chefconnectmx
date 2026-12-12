<?php

declare(strict_types=1);

namespace App\Domain\Cms;

use App\Domain\Shared\Text;

/**
 * Utilidades de texto del contenido: distinguir prosa (lo que se cuenta, se resume y se traduce) de valores técnicos
 * (variantes de estilo, ids, URLs), quitar HTML y extraer enlaces de un texto enriquecido.
 */
final class ContentText
{
    /** Propiedades que nunca son prosa (en minúsculas). */
    private const NON_PROSE_KEYS = [
        'id', 'type', 'mediaid', 'blockid', 'variant', 'background', 'spacing', 'width', 'align', 'alignment', 'animation',
        'columns', 'ratio', 'layout', 'tone', 'theme', 'size', 'icon', 'provider', 'hideon', 'as', 'level', 'kind', 'style',
        'mode', 'position', 'offset', 'allytype', 'zoneslug', 'occasion', 'occasions', 'sort', 'source', 'format', 'color',
        'target', 'rel', 'anchor', 'locale',
    ];

    /** HTML → texto plano con los espacios colapsados. */
    public static function plain(string $value): string
    {
        $text = str_contains($value, '<') ? strip_tags(str_replace(['<br', '</p>', '</li>', '</h'], [' <br', ' </p>', ' </li>', ' </h'], $value)) : $value;
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return Text::trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    /** ¿Parece un valor técnico (`night`, `left`, `fade-in`, `#B28D42`, `42`) y no texto para personas? */
    public static function isToken(string $value): bool
    {
        $value = trim($value);

        return $value === '' || is_numeric($value) || preg_match('/^[a-z0-9_\-:.\/#]{1,40}$/', $value) === 1;
    }

    /** ¿Este texto es prosa del contenido? */
    public static function isProse(string $key, string $value): bool
    {
        return ! in_array(strtolower($key), self::NON_PROSE_KEYS, true)
            && ! UrlRules::isUrlKey($key)
            && ! self::isToken($value);
    }

    /**
     * Enlaces `<a href="…">texto</a>` de un HTML.
     *
     * @return list<ContentLink>
     */
    public static function anchors(string $html): array
    {
        if (! str_contains($html, '<a')) {
            return [];
        }
        preg_match_all('/<a\b([^>]*)>(.*?)<\/a>/is', $html, $matches, PREG_SET_ORDER);
        $links = [];
        foreach ($matches as $match) {
            if (preg_match('/\bhref\s*=\s*("([^"]*)"|\'([^\']*)\')/i', $match[1], $href) !== 1) {
                continue;
            }
            $rel = preg_match('/\brel\s*=\s*("([^"]*)"|\'([^\']*)\')/i', $match[1], $relMatch) === 1 ? ($relMatch[2] !== '' ? $relMatch[2] : ($relMatch[3] ?? '')) : '';
            $url = html_entity_decode($href[2] !== '' ? $href[2] : ($href[3] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $links[] = new ContentLink($url, mb_substr(self::plain($match[2]), 0, 200), $rel);
        }

        return $links;
    }

    /** Recorta en el límite de palabra más cercano y agrega "…" si hizo falta. */
    public static function truncate(string $text, int $max): string
    {
        if (mb_strlen($text) <= $max) {
            return $text;
        }
        $cut = mb_substr($text, 0, $max - 1);
        $space = mb_strrpos($cut, ' ');
        if ($space !== false && $space > (int) ($max * 0.6)) {
            $cut = mb_substr($cut, 0, $space);
        }

        return rtrim($cut, ' ,;:.-').'…';
    }
}
