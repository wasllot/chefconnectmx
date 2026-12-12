<?php

declare(strict_types=1);

namespace App\Domain\Cms;

/**
 * Reglas de URL del contenido editable (docs/research/03 §6.4 y §6.8): solo `https:`, `mailto:`, `tel:` o rutas relativas del
 * sitio. Nada de `javascript:`, `data:`, `vbscript:`, `file:`, `http:` ni `//host` (relativo al protocolo).
 *
 * Una propiedad es una URL si su nombre es `href`, `url`, `src` o `link`, o termina en `Url`, `Href`, `Link` o `Src`
 * (`ctaHref`, `videoUrl`…): el front debe nombrar así sus campos de enlace.
 */
final class UrlRules
{
    private const URL_KEYS = ['href', 'url', 'src', 'link'];

    public static function isUrlKey(string $key): bool
    {
        return in_array(strtolower($key), self::URL_KEYS, true) || preg_match('/[a-z0-9](Url|Href|Link|Src)$/', $key) === 1;
    }

    /** ¿Es una URL de imagen/recurso (`src`, `imageSrc`)? No cuenta como enlace. */
    public static function isSourceKey(string $key): bool
    {
        return strtolower($key) === 'src' || str_ends_with($key, 'Src');
    }

    /** ¿Empieza con un esquema peligroso? (ignora espacios y caracteres de control delante, como hacen los navegadores). */
    public static function hasDangerousScheme(string $value): bool
    {
        $compact = (string) preg_replace('/[\x00-\x20]+/', '', $value);

        return preg_match('/^(javascript|vbscript|data|file):/i', $compact) === 1;
    }

    /** ¿Es una URL permitida en el contenido? Vacía cuenta como válida (campo sin enlace). */
    public static function isSafe(string $value): bool
    {
        $url = trim($value);
        if ($url === '') {
            return true;
        }
        if (preg_match('/[\x00-\x1F\x7F\\\\]/', $url) === 1 || str_starts_with($url, '//')) {
            return false;
        }
        if (preg_match('/^[a-z][a-z0-9+.\-]*:/i', $url) !== 1) {
            // Sin esquema: ruta relativa del sitio (`/nosotros`, `#faq`, `?tipo=chef`, `nosotros`).
            return true;
        }

        return preg_match('#^https://[^\s/?\#@]+#i', $url) === 1
            || preg_match('/^mailto:[^\s]+$/i', $url) === 1
            || preg_match('/^tel:\+?[0-9().\-\s]{3,30}$/i', $url) === 1;
    }

    /**
     * ¿Es una ruta interna del sitio (relativa o absoluta a uno de sus hosts)? Devuelve la ruta (sin query) o null.
     *
     * @param  list<string>  $siteHosts
     */
    public static function internalPath(string $value, array $siteHosts): ?string
    {
        $url = trim($value);
        if ($url === '' || str_starts_with($url, '#') || str_starts_with($url, '?') || str_starts_with($url, '//')) {
            return null;
        }
        if (str_starts_with($url, '/')) {
            return (string) (parse_url($url, PHP_URL_PATH) ?? '/');
        }
        if (preg_match('#^https?://#i', $url) === 1) {
            $host = strtolower((string) parse_url($url, PHP_URL_HOST));

            return in_array($host, $siteHosts, true) ? (string) (parse_url($url, PHP_URL_PATH) ?? '/') : null;
        }

        return null;
    }
}
