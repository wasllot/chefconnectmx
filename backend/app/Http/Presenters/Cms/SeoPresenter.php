<?php

declare(strict_types=1);

namespace App\Http\Presenters\Cms;

use App\Application\Ports\Cms\SeoEntityRef;
use App\Application\UseCases\Seo\ImportReport;
use App\Application\UseCases\Seo\LinkSuggestion;
use App\Application\UseCases\Seo\RedirectSnapshot;
use App\Application\UseCases\Seo\ResolvedSeo;
use App\Application\UseCases\Seo\SeoAlternate;
use App\Application\UseCases\Seo\SeoAuditItem;
use App\Application\UseCases\Seo\SeoAuditReport;
use App\Application\UseCases\Seo\SeoImage;
use App\Application\UseCases\Seo\SeoIndexEntry;
use App\Application\UseCases\Seo\SeoSettingsView;
use App\Domain\Seo\NotFound\NotFoundEntry;
use App\Domain\Seo\Redirects\RedirectHop;
use App\Domain\Seo\Redirects\RedirectRule;
use App\Domain\Seo\Redirects\RedirectTrace;
use App\Domain\Seo\SeoMeta;
use App\Domain\Seo\SeoSettings;
use App\Domain\Seo\SeoTemplateSet;
use App\Domain\Shared\Locale;
use App\Http\Presenters\Json;
use stdClass;

/** JSON del módulo SEO: SEO resuelto (para `generateMetadata`), metadatos, plantillas, ajustes, redirecciones, 404 y auditoría. */
final class SeoPresenter
{
    /** @return array<string, mixed> */
    public static function resolved(ResolvedSeo $seo): array
    {
        $c = $seo->composed;
        $image = $seo->image === null ? null : self::image($seo->image);

        return [
            'title' => $c->title,
            'description' => $c->description,
            'canonical' => $c->canonical,
            'robots' => [
                'index' => $c->robotsIndex,
                'follow' => $c->robotsFollow,
                'advanced' => $c->robotsAdvanced->toArray(),
                'content' => $c->robotsContent(),
            ],
            'openGraph' => [
                'title' => $c->ogTitle,
                'description' => $c->ogDescription,
                'type' => $seo->ogType,
                'url' => $c->canonical,
                'locale' => $seo->locale === Locale::Es ? 'es_MX' : 'en_US',
                'siteName' => $seo->siteName,
                'image' => $image,
            ],
            'twitter' => [
                'card' => $c->twitterCard->value,
                'title' => $c->ogTitle,
                'description' => $c->ogDescription,
                'image' => $image,
            ],
            'alternates' => array_map(static fn (SeoAlternate $a): array => ['locale' => $a->locale->value, 'path' => $a->path, 'url' => $a->url], $seo->alternates),
            'schema' => ['type' => $c->schemaType, 'overrides' => self::object($c->schemaOverrides)],
            'breadcrumbTitle' => $c->breadcrumbTitle,
            'focusKeyphrase' => $c->focusKeyphrase,
            'cornerstone' => $c->cornerstone,
            'sitemapInclude' => $c->sitemapInclude,
        ];
    }

    /** @return array<string, mixed> */
    public static function meta(SeoMeta $meta, bool $exists): array
    {
        return [
            'entityType' => $meta->entityType->value,
            'entityId' => $meta->entityId,
            'locale' => $meta->locale->value,
            'exists' => $exists,
            'seoTitle' => $meta->seoTitle,
            'metaDescription' => $meta->metaDescription,
            'focusKeyphrase' => $meta->focusKeyphrase,
            'relatedKeyphrases' => $meta->relatedKeyphrases,
            'canonicalUrl' => $meta->canonicalUrl,
            'robotsIndex' => $meta->robotsIndex,
            'robotsFollow' => $meta->robotsFollow,
            'robotsAdvanced' => $meta->robotsAdvanced->toArray(),
            'ogTitle' => $meta->ogTitle,
            'ogDescription' => $meta->ogDescription,
            'ogImageMediaId' => $meta->ogImageMediaId,
            'twitterCard' => $meta->twitterCard->value,
            'schemaType' => $meta->schemaType,
            'schemaOverrides' => self::object($meta->schemaOverrides),
            'breadcrumbTitle' => $meta->breadcrumbTitle,
            'cornerstone' => $meta->cornerstone,
            'sitemapInclude' => $meta->sitemapInclude,
            'scoreSeo' => $meta->scoreSeo,
            'scoreReadability' => $meta->scoreReadability,
            'analysisSnapshot' => $meta->analysisSnapshot === null ? null : self::object($meta->analysisSnapshot),
            'analyzedAt' => Json::date($meta->analyzedAt),
            'updatedBy' => $meta->updatedBy,
            'updatedAt' => Json::date($meta->updatedAt),
        ];
    }

    /** @return array<string, mixed> */
    public static function template(SeoTemplateSet $template): array
    {
        return [
            'entityType' => $template->entityType->value,
            'locale' => $template->locale->value,
            'titleTpl' => $template->titleTemplate,
            'descriptionTpl' => $template->descriptionTemplate,
            'ogTitleTpl' => $template->ogTitleTemplate,
            'ogDescriptionTpl' => $template->ogDescriptionTemplate,
            'robotsDefault' => ['index' => $template->robotsIndex, 'follow' => $template->robotsFollow],
            'schemaType' => $template->schemaType,
            'isDefault' => $template->updatedAt === null,
            'updatedAt' => Json::date($template->updatedAt),
        ];
    }

    /** @return array<string, mixed> */
    public static function settings(SeoSettings $settings): array
    {
        $map = $settings->toMap();
        $map['verification'] = self::object($settings->verification);

        return $map;
    }

    /** @return array<string, mixed> */
    public static function publicSettings(SeoSettingsView $view): array
    {
        $organization = $view->settings->organization;
        $organization['logo'] = $view->logo === null ? null : MediaPresenter::ref($view->logo);

        return [
            'siteName' => $view->settings->siteName,
            'separator' => $view->settings->separator,
            'defaultOgImage' => $view->defaultOgImage === null ? null : MediaPresenter::ref($view->defaultOgImage),
            'organization' => $organization,
            'robotsTxt' => $view->settings->robotsTxt,
            'llmsTxt' => $view->settings->llmsTxt,
            'verification' => self::object($view->settings->verification),
        ];
    }

    /** @return array<string, mixed> */
    public static function redirect(RedirectRule $rule): array
    {
        return [
            'id' => $rule->id,
            'source' => $rule->sourcePath,
            'matchType' => $rule->matchType->value,
            'target' => $rule->target,
            'statusCode' => $rule->statusCode,
            'preserveQuery' => $rule->preserveQuery,
            'isActive' => $rule->isActive,
            'origin' => $rule->origin->value,
            'locale' => $rule->locale?->value,
            'hits' => $rule->hits,
            'lastHitAt' => Json::date($rule->lastHitAt),
            'note' => $rule->note,
            'createdBy' => $rule->createdBy,
            'createdAt' => Json::date($rule->createdAt),
            'updatedAt' => Json::date($rule->updatedAt),
        ];
    }

    /** @return array{version: string, rules: list<array{m: string, s: string, t: string, c: int, q: bool}>} */
    public static function snapshot(RedirectSnapshot $snapshot): array
    {
        return [
            'version' => $snapshot->version,
            'rules' => array_map(static fn (RedirectRule $r): array => [
                'm' => $r->matchType->value,
                's' => $r->sourcePath,
                't' => $r->target,
                'c' => $r->statusCode,
                'q' => $r->preserveQuery,
            ], $snapshot->rules),
        ];
    }

    /** @return array{chain: list<array{from: string, to: string, status: int}>, loop: bool} */
    public static function trace(RedirectTrace $trace): array
    {
        return [
            'chain' => array_map(static fn (RedirectHop $h): array => ['from' => $h->from, 'to' => $h->to, 'status' => $h->status], $trace->chain),
            'loop' => $trace->loop,
        ];
    }

    /** @return array<string, mixed> */
    public static function notFound(NotFoundEntry $entry): array
    {
        return [
            'id' => $entry->id,
            'path' => $entry->path,
            'locale' => $entry->locale?->value,
            'referrerHost' => $entry->referrerHost,
            'hits' => $entry->hits,
            'firstSeenAt' => Json::date($entry->firstSeenAt),
            'lastSeenAt' => Json::date($entry->lastSeenAt),
            'status' => $entry->status->value,
            'redirectId' => $entry->redirectId,
        ];
    }

    /** @return array{created: int, skipped: int, errors: list<array{line: int, message: string}>} */
    public static function importReport(ImportReport $report): array
    {
        return ['created' => $report->created, 'skipped' => $report->skipped, 'errors' => $report->errors];
    }

    /** @return array{entityType: string, entityId: string, label: string} */
    public static function entityRef(SeoEntityRef $ref): array
    {
        return ['entityType' => $ref->entityType->value, 'entityId' => $ref->entityId, 'label' => $ref->label];
    }

    /** @return array{title: string, path: string, type: string} */
    public static function linkSuggestion(LinkSuggestion $suggestion): array
    {
        return ['title' => $suggestion->title, 'path' => $suggestion->path, 'type' => $suggestion->type];
    }

    /**
     * Entrada de `GET /seo/index` (sitemap): las rutas y el «va al sitemap» por idioma son objetos con las claves de todos los
     * idiomas.
     *
     * @return array<string, mixed>
     */
    public static function indexEntry(SeoIndexEntry $entry): array
    {
        $entity = $entry->entity;
        $paths = [];
        $sitemap = [];
        foreach (Locale::cases() as $locale) {
            $paths[$locale->value] = $entity->paths[$locale->value] ?? null;
            $sitemap[$locale->value] = $entry->sitemap[$locale->value] ?? false;
        }

        return [
            'entityType' => $entity->type->value,
            'entityId' => $entity->id,
            'slug' => $entity->slug,
            'allyType' => $entity->allyType,
            'paths' => $paths,
            'sitemap' => $sitemap,
            'updatedAt' => Json::date($entity->updatedAt),
        ];
    }

    /** @return array<string, mixed> */
    public static function audit(SeoAuditReport $report): array
    {
        $items = static fn (array $list): array => array_map(self::auditItem(...), $list);
        $groups = static fn (array $groups): array => array_map(
            static fn (array $group): array => ['value' => $group['value'], 'items' => array_map(self::auditItem(...), $group['items'])],
            $groups,
        );

        return [
            'generatedAt' => Json::date($report->generatedAt),
            'totals' => ['publishedPages' => $report->publishedPages, 'activeRedirects' => $report->activeRedirects],
            'missingTitle' => $items($report->missingTitle),
            'missingDescription' => $items($report->missingDescription),
            'duplicateTitles' => $groups($report->duplicateTitles),
            'duplicateDescriptions' => $groups($report->duplicateDescriptions),
            'noindex' => $items($report->noindex),
            'missingTranslation' => $items($report->missingTranslation),
            'orphans' => $items($report->orphans),
            'lowScores' => $items($report->lowScores),
            'redirectChains' => array_map(
                static fn (array $chain): array => ['from' => $chain['from']] + self::trace($chain['trace']),
                $report->redirectChains,
            ),
        ];
    }

    /** @return array{entityType: string, entityId: string, locale: string, label: string, path: string} */
    public static function auditItem(SeoAuditItem $item): array
    {
        return ['entityType' => $item->entityType, 'entityId' => $item->entityId, 'locale' => $item->locale->value, 'label' => $item->label, 'path' => $item->path];
    }

    /** @return array<string, mixed> */
    private static function image(SeoImage $image): array
    {
        return ['path' => $image->path, 'width' => $image->width, 'height' => $image->height, 'alt' => $image->alt, 'mediaId' => $image->mediaId];
    }

    /**
     * Un mapa como objeto JSON (`{}` cuando está vacío, nunca `[]`).
     *
     * @param  array<mixed>  $map
     * @return array<mixed>|stdClass
     */
    private static function object(array $map): array|stdClass
    {
        return $map === [] ? new stdClass : $map;
    }
}
