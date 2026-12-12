<?php

declare(strict_types=1);

namespace App\Application\UseCases\Cms;

use App\Domain\Seo\SeoEntityType;
use App\Domain\Shared\Locale;

/**
 * Etiquetas de caché que el front pone a sus `fetch` y que la API manda invalidar al publicar (§6.6). Las rutas van sin prefijo
 * de idioma: `cms:path:es:/nosotros`, `cms:path:en:/` (portada).
 */
final class CacheTags
{
    /** Todo el contenido del CMS. */
    public const CMS = 'cms';

    /** Índice de páginas para el sitemap (`GET /cms/pages/index`). */
    public const SITEMAP = 'cms:sitemap';

    /** Globales de todos los idiomas. */
    public const GLOBALS = 'cms:globals';

    /** Instantánea de redirecciones del `proxy.ts`. */
    public const REDIRECTS = 'cms:redirects';

    /** Todo lo SEO resuelto (plantillas y ajustes cambian títulos de todo el sitio). */
    public const SEO = 'seo';

    public const SEO_SETTINGS = 'seo:settings';

    public static function page(Locale $locale, string $path): string
    {
        return "cms:path:{$locale->value}:{$path}";
    }

    public static function globals(Locale $locale): string
    {
        return "cms:globals:{$locale->value}";
    }

    /** SEO de una entidad del catálogo (`seo:ally:<id>`, `seo:zone:<id>`, `seo:occasion:christmas`). */
    public static function entity(SeoEntityType $type, string $id): string
    {
        return "seo:{$type->value}:{$id}";
    }
}
