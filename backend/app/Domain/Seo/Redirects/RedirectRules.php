<?php

declare(strict_types=1);

namespace App\Domain\Seo\Redirects;

use App\Domain\Cms\CmsError;
use App\Domain\Shared\Locale;
use App\Domain\Shared\Result;
use App\Domain\Shared\Text;

/**
 * Validación y normalización de redirecciones (§3.5.8).
 *
 * Las rutas son las que ve el front, **con** prefijo de idioma si lo tienen (`/es/nosotros`, `/our-chefs`), normalizadas igual
 * que debe hacerlo el `proxy.ts`: sin query ni fragmento, minúsculas, una sola barra y sin barra final (salvo `/`).
 */
final class RedirectRules
{
    public const STATUS_CODES = [301, 302, 307, 308, 410, 451];

    /** Códigos que no redirigen: el recurso ya no existe (410) o no está disponible por motivos legales (451). */
    public const GONE_CODES = [410, 451];

    public const MAX_SOURCE = 255;

    public const MAX_TARGET = 500;

    public const MAX_HOPS = 10;

    public static function normalizePath(string $raw): string
    {
        $path = preg_split('/[?#]/', Text::trim($raw), 2)[0] ?? '';
        $path = '/'.ltrim(mb_strtolower(str_replace('\\', '/', $path)), '/');
        $path = (string) preg_replace('#/+#', '/', $path);

        return $path === '/' ? '/' : rtrim($path, '/');
    }

    /** @return Result<string> */
    public static function source(string $raw, RedirectMatchType $type): Result
    {
        $raw = Text::trim($raw);
        if ($raw === '') {
            return CmsError::invalid('source', 'El origen es obligatorio', 'invalid_source');
        }
        if (mb_strlen($raw) > self::MAX_SOURCE || preg_match('/[\x00-\x1F\x7F]/', $raw) === 1) {
            return CmsError::invalid('source', 'El origen no puede pasar de '.self::MAX_SOURCE.' caracteres', 'invalid_source');
        }
        if ($type === RedirectMatchType::Regex) {
            return @preg_match(self::compile($raw), '') === false
                ? CmsError::invalid('source', 'La expresión regular no es válida', 'invalid_regex')
                : Result::ok($raw);
        }
        if (preg_match('#^[a-z][a-z0-9+.\-]*://#i', $raw) === 1) {
            return CmsError::invalid('source', 'El origen es una ruta del sitio (sin dominio): /ruta-antigua', 'invalid_source');
        }
        $path = self::normalizePath($raw);
        if ($type === RedirectMatchType::Prefix && $path === '/') {
            return CmsError::invalid('source', 'Un prefijo no puede ser "/": redirigiría todo el sitio', 'invalid_source');
        }

        return Result::ok($path);
    }

    /**
     * Destino: una ruta del sitio (`/es/allies?type=chef`) o una URL absoluta http/https. En 410/451 no hay destino.
     *
     * @return Result<string>
     */
    public static function target(string $raw, int $statusCode): Result
    {
        if (in_array($statusCode, self::GONE_CODES, true)) {
            return Result::ok('');
        }
        $target = Text::trim($raw);
        if ($target === '') {
            return CmsError::invalid('target', 'El destino es obligatorio', 'invalid_target');
        }
        if (mb_strlen($target) > self::MAX_TARGET || preg_match('/[\x00-\x20\x7F\\\\]/', $target) === 1) {
            return CmsError::invalid('target', 'El destino no es válido (sin espacios, hasta '.self::MAX_TARGET.' caracteres)', 'invalid_target');
        }
        $isPath = str_starts_with($target, '/') && ! str_starts_with($target, '//');
        if (! $isPath && preg_match('#^https?://[^\s/?\#]+#i', $target) !== 1) {
            return CmsError::invalid('target', 'El destino debe ser una ruta del sitio (/…) o una URL http(s)', 'invalid_target');
        }

        return Result::ok($target);
    }

    /** @return Result<int> */
    public static function statusCode(int $code): Result
    {
        return in_array($code, self::STATUS_CODES, true)
            ? Result::ok($code)
            : CmsError::invalid('statusCode', 'Código no permitido (301, 302, 307, 308, 410 o 451)', 'invalid_status');
    }

    /** Idioma de una ruta de origen (su primer segmento), si es `/es/…` o `/en/…`. */
    public static function localeOf(string $source, RedirectMatchType $type): ?Locale
    {
        if ($type === RedirectMatchType::Regex) {
            return null;
        }
        $first = explode('/', ltrim($source, '/'), 2)[0];

        return Locale::tryFrom($first);
    }

    /** Patrón PCRE de una expresión de usuario (delimitador `~`, UTF-8). */
    public static function compile(string $pattern): string
    {
        return '~'.str_replace('~', '\~', $pattern).'~u';
    }
}
