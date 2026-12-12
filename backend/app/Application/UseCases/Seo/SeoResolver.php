<?php

declare(strict_types=1);

namespace App\Application\UseCases\Seo;

use App\Application\Ports\Clock;
use App\Application\Ports\Cms\MediaRepository;
use App\Application\Ports\Cms\PageTranslationRef;
use App\Application\Ports\Cms\SeoEntity;
use App\Application\Ports\Cms\SeoMetaRepository;
use App\Application\Ports\Cms\SeoSettingsRepository;
use App\Application\Ports\Cms\SeoTemplateRepository;
use App\Application\UseCases\Cms\CmsSettings;
use App\Domain\Cms\Media\MediaAsset;
use App\Domain\Cms\Media\MediaVariant;
use App\Domain\Cms\Page;
use App\Domain\Cms\PageContent;
use App\Domain\Cms\PageStatus;
use App\Domain\Seo\SeoComposer;
use App\Domain\Seo\SeoEntityType;
use App\Domain\Seo\SeoTemplateSet;
use App\Domain\Shared\Locale;
use DateTimeZone;

/**
 * Resuelve el SEO de una página del builder o de una entidad del catálogo con una sola fuente de verdad (la API): plantilla del
 * tipo e idioma (o la de fábrica) + metadatos propios + variables de la entidad + ajustes del sitio.
 *
 * Imagen para compartir (§3.5.1): la propia (OG) → la primera imagen del contenido → la foto de la entidad → la del sitio.
 */
final class SeoResolver
{
    /** Ancho preferido de la imagen para compartir (recomendado 1200×630). */
    private const OG_WIDTH = 1200;

    public function __construct(
        private readonly SeoTemplateRepository $templates,
        private readonly SeoMetaRepository $metas,
        private readonly SeoSettingsRepository $settings,
        private readonly MediaRepository $media,
        private readonly CmsSettings $cms,
        private readonly Clock $clock,
    ) {}

    /** @param  list<PageTranslationRef>  $translations  Páginas del grupo de traducción (solo cuentan las publicadas). */
    public function forPage(Page $page, PageContent $content, array $translations): ResolvedSeo
    {
        $paths = [$page->locale->value => $page->path->value];
        foreach ($translations as $translation) {
            if ($translation->status === PageStatus::Published && $translation->pageId !== $page->id) {
                $paths[$translation->locale->value] = $translation->path;
            }
        }
        $vars = ['title' => $page->title, 'excerpt' => $content->excerpt(), 'page' => ''];

        return $this->resolve(SeoEntityType::Page, $page->id, $page->locale, $page->path->value, $paths, $vars, $content->mediaIds(), null);
    }

    public function forEntity(SeoEntity $entity, Locale $locale): ResolvedSeo
    {
        return $this->resolve($entity->type, $entity->id, $locale, $entity->paths[$locale->value] ?? '/', $entity->paths, $entity->vars, [], $entity->imagePath);
    }

    /**
     * @param  array<string, string>  $paths  idioma → ruta sin prefijo
     * @param  array<string, string>  $vars
     * @param  list<string>  $contentMediaIds
     */
    private function resolve(
        SeoEntityType $type,
        string $entityId,
        Locale $locale,
        string $path,
        array $paths,
        array $vars,
        array $contentMediaIds,
        ?string $entityImagePath,
    ): ResolvedSeo {
        $settings = $this->settings->load();
        $template = $this->templates->find($type, $locale) ?? SeoTemplateSet::fallback($type, $locale);
        $meta = $this->metas->find($type, $entityId, $locale);
        $vars += [
            'sitename' => $settings->siteName,
            'currentyear' => $this->clock->now()->setTimezone(new DateTimeZone('America/Mexico_City'))->format('Y'),
        ];
        $composed = SeoComposer::compose($template, $meta, $vars, $settings->separator, $this->cms->publicUrl($locale, $path));

        $alternates = [];
        foreach (Locale::cases() as $alternate) {
            $alternatePath = $paths[$alternate->value] ?? null;
            if ($alternatePath !== null) {
                $alternates[] = new SeoAlternate($alternate, $alternatePath, $this->cms->publicUrl($alternate, $alternatePath));
            }
        }

        return new ResolvedSeo(
            locale: $locale,
            composed: $composed,
            image: $this->image($composed->ogImageMediaId, $contentMediaIds, $entityImagePath, $settings->defaultOgImageMediaId, $locale),
            alternates: $alternates,
            siteName: $settings->siteName,
            ogType: $type === SeoEntityType::Ally ? 'profile' : 'website',
        );
    }

    /** @param  list<string>  $contentMediaIds */
    private function image(?string $own, array $contentMediaIds, ?string $entityImagePath, ?string $siteDefault, Locale $locale): ?SeoImage
    {
        $first = $this->firstImage(array_values(array_filter([$own, ...$contentMediaIds], 'is_string')), $locale);
        if ($first !== null) {
            return $first;
        }
        if ($entityImagePath !== null && $entityImagePath !== '') {
            return new SeoImage($entityImagePath, null, null, '', null);
        }

        return $siteDefault === null ? null : $this->firstImage([$siteDefault], $locale);
    }

    /** @param  list<string>  $ids */
    private function firstImage(array $ids, Locale $locale): ?SeoImage
    {
        if ($ids === []) {
            return null;
        }
        $assets = $this->media->findMany($ids);
        foreach ($ids as $id) {
            $asset = $assets[$id] ?? null;
            if ($asset !== null && $asset->isImage()) {
                return self::seoImage($asset, $locale);
            }
        }

        return null;
    }

    /** El derivado más chico que cubre 1200 px de ancho (o el más grande que haya); el original si no hay derivados. */
    private static function seoImage(MediaAsset $asset, Locale $locale): SeoImage
    {
        $variants = $asset->variants;
        usort($variants, static fn (MediaVariant $a, MediaVariant $b): int => $a->width <=> $b->width);
        $chosen = null;
        foreach ($variants as $variant) {
            $chosen = $variant;
            if ($variant->width >= self::OG_WIDTH) {
                break;
            }
        }

        return $chosen === null
            ? new SeoImage($asset->path, $asset->width, $asset->height, $asset->alt->pick($locale), $asset->id)
            : new SeoImage($chosen->path, $chosen->width, $chosen->height, $asset->alt->pick($locale), $asset->id);
    }
}
