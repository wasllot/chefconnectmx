<?php

declare(strict_types=1);

namespace App\Domain\Seo;

/**
 * Combina plantilla del tipo + metadatos propios + variables de la entidad (§3.5.1–3.5.2):
 *
 *  - Título/descripción: el propio si no está vacío (también admite variables); si no, la plantilla.
 *  - OG: el propio; si no, la plantilla OG; si no, el título/descripción ya resueltos.
 *  - Robots: los propios o los de la plantilla. Una página `noindex` nunca va al sitemap.
 *  - Canonical: el propio (validado al guardar) o la URL de la página con prefijo de idioma.
 */
final class SeoComposer
{
    /** @param  array<string, string>  $vars */
    public static function compose(SeoTemplateSet $template, ?SeoMeta $meta, array $vars, string $separator, string $defaultCanonical): ComposedSeo
    {
        $render = static fn (string $tpl): string => SeoTemplateRenderer::render($tpl, $vars, $separator);

        $title = $render(self::filled($meta?->seoTitle) ?? $template->titleTemplate);
        $description = $render(self::filled($meta?->metaDescription) ?? $template->descriptionTemplate);
        $ogTitle = self::filled($meta?->ogTitle) !== null
            ? $render((string) $meta?->ogTitle)
            : ($template->ogTitleTemplate !== null ? $render($template->ogTitleTemplate) : $title);
        $ogDescription = self::filled($meta?->ogDescription) !== null
            ? $render((string) $meta?->ogDescription)
            : ($template->ogDescriptionTemplate !== null ? $render($template->ogDescriptionTemplate) : $description);

        $index = self::indexable($template, $meta);

        return new ComposedSeo(
            title: $title,
            description: $description,
            ogTitle: $ogTitle === '' ? $title : $ogTitle,
            ogDescription: $ogDescription === '' ? $description : $ogDescription,
            canonical: self::filled($meta?->canonicalUrl) ?? $defaultCanonical,
            robotsIndex: $index,
            robotsFollow: $meta !== null ? $meta->robotsFollow : $template->robotsFollow,
            robotsAdvanced: $meta !== null ? $meta->robotsAdvanced : new RobotsAdvanced,
            twitterCard: $meta !== null ? $meta->twitterCard : TwitterCard::SummaryLargeImage,
            schemaType: self::filled($meta?->schemaType) ?? $template->schemaType,
            schemaOverrides: $meta !== null ? $meta->schemaOverrides : [],
            breadcrumbTitle: self::filled($meta?->breadcrumbTitle),
            sitemapInclude: self::inSitemap($template, $meta),
            focusKeyphrase: self::filled($meta?->focusKeyphrase),
            cornerstone: $meta !== null && $meta->cornerstone,
            ogImageMediaId: $meta?->ogImageMediaId,
        );
    }

    /** `index` propio si la entidad tiene metadatos guardados; si no, el de la plantilla del tipo e idioma. */
    public static function indexable(SeoTemplateSet $template, ?SeoMeta $meta): bool
    {
        return $meta !== null ? $meta->robotsIndex : $template->robotsIndex;
    }

    /** ¿Va al sitemap? Solo si es indexable y no se sacó a mano (`sitemapInclude: false`). Lo usan `resolve` y el índice. */
    public static function inSitemap(SeoTemplateSet $template, ?SeoMeta $meta): bool
    {
        return self::indexable($template, $meta) && ($meta === null || $meta->sitemapInclude);
    }

    private static function filled(?string $value): ?string
    {
        return $value === null || trim($value) === '' ? null : $value;
    }
}
