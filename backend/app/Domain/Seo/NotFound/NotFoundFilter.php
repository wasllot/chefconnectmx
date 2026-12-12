<?php

declare(strict_types=1);

namespace App\Domain\Seo\NotFound;

use App\Domain\Seo\Redirects\RedirectRules;

/**
 * Qué 404 vale la pena registrar (§3.5.8): se ignoran los sondeos de bots a WordPress y archivos técnicos (`/wp-login.php`,
 * `/.env`, `*.php`…) para no llenar la tabla. Las rutas se guardan normalizadas como las redirecciones.
 */
final class NotFoundFilter
{
    public const MAX_PATH = 500;

    private const IGNORED = [
        '#^/wp-#',
        '#/wp-(admin|content|includes|login|json|config)#',
        '#\.(php\d?|asp|aspx|jsp|cgi|pl|sql|bak|old|zip|tar|gz|rar|7z|ini|log|ya?ml|env|sh|bat|exe|dll)$#',
        '#/\.[a-z0-9_-]+#',
        '#^/(cgi-bin|phpmyadmin|pma|myadmin|mysql|vendor|xmlrpc|autodiscover|owa|ecp|actuator|telescope|horizon|server-status)\b#',
        '#^/(_next|api|static)/#',
        '#^/(favicon|apple-touch-icon|browserconfig|ads\.txt|app-ads\.txt|security\.txt|humans\.txt)#',
    ];

    public static function normalize(string $raw): string
    {
        return mb_substr(RedirectRules::normalizePath($raw), 0, self::MAX_PATH);
    }

    public static function shouldIgnore(string $path): bool
    {
        foreach (self::IGNORED as $pattern) {
            if (preg_match($pattern, $path) === 1) {
                return true;
            }
        }

        return false;
    }

    /** Host del referente (`google.com`), sin ruta ni query (no se guardan datos de la visita). */
    public static function referrerHost(?string $referrer): ?string
    {
        if ($referrer === null || trim($referrer) === '') {
            return null;
        }
        $host = parse_url(trim($referrer), PHP_URL_HOST);

        return is_string($host) && $host !== '' ? mb_substr(strtolower($host), 0, 190) : null;
    }
}
