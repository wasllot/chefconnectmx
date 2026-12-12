<?php

declare(strict_types=1);

namespace App\Application\UseCases\Seo;

use App\Application\Ports\Cms\SeoEntityDirectory;
use App\Application\Ports\Cms\SeoMetaRepository;
use App\Application\Ports\Cms\SeoTemplateRepository;
use App\Domain\Seo\SeoComposer;
use App\Domain\Seo\SeoEntityType;
use App\Domain\Seo\SeoTemplateSet;
use App\Domain\Shared\Locale;

/**
 * `GET /seo/index`: las entidades públicas del catálogo (aliados publicados, zonas, ocasiones y el listado) con lo que el
 * sitemap necesita en una sola llamada: id (para las etiquetas de caché `seo:{tipo}:{id}`), slug, rutas por idioma, fecha real
 * de cambio y si cada idioma va al sitemap. La regla es la misma que la de `GET /seo/resolve` (`SeoComposer::inSitemap`):
 * metadatos propios si existen; si no, la plantilla del tipo e idioma.
 */
final class GetSeoIndex
{
    private const TYPES = [SeoEntityType::Ally, SeoEntityType::Zone, SeoEntityType::Occasion, SeoEntityType::Listing];

    public function __construct(
        private readonly SeoEntityDirectory $directory,
        private readonly SeoTemplateRepository $templates,
        private readonly SeoMetaRepository $metas,
    ) {}

    /** @return list<SeoIndexEntry> */
    public function execute(): array
    {
        $metas = [];
        foreach ($this->metas->allOfTypes(self::TYPES) as $meta) {
            $metas[$meta->entityType->value][$meta->entityId][$meta->locale->value] = $meta;
        }
        /** @var array<string, SeoTemplateSet> $templates */
        $templates = [];
        foreach (self::TYPES as $type) {
            foreach (Locale::cases() as $locale) {
                $templates["{$type->value}:{$locale->value}"] = $this->templates->find($type, $locale) ?? SeoTemplateSet::fallback($type, $locale);
            }
        }

        $entries = [];
        foreach ($this->directory->all() as $entity) {
            $sitemap = [];
            foreach (Locale::cases() as $locale) {
                $template = $templates["{$entity->type->value}:{$locale->value}"];
                $sitemap[$locale->value] = SeoComposer::inSitemap($template, $metas[$entity->type->value][$entity->id][$locale->value] ?? null);
            }
            $entries[] = new SeoIndexEntry($entity, $sitemap);
        }

        return $entries;
    }
}
