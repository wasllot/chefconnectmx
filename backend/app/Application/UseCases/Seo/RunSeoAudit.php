<?php

declare(strict_types=1);

namespace App\Application\UseCases\Seo;

use App\Application\Ports\Clock;
use App\Application\Ports\Cms\CmsQueries;
use App\Application\Ports\Cms\RedirectRepository;
use App\Application\Ports\Cms\SeoMetaRepository;
use App\Application\UseCases\Cms\CmsSettings;
use App\Domain\Cms\PageStatus;
use App\Domain\Seo\Redirects\RedirectEngine;
use App\Domain\Seo\Redirects\RedirectMatchType;
use App\Domain\Seo\SeoEntityType;

/** Auditoría SEO del sitio (ver `SeoAuditReport`). Recorre las páginas publicadas con el mismo resolutor que el sitio público. */
final class RunSeoAudit
{
    /** Debajo de este puntaje SEO (0–100) una página se señala. */
    public const LOW_SCORE = 50;

    public function __construct(
        private readonly CmsQueries $queries,
        private readonly SeoResolver $resolver,
        private readonly SeoMetaRepository $metas,
        private readonly RedirectRepository $redirects,
        private readonly CmsSettings $settings,
        private readonly Clock $clock,
    ) {}

    public function execute(): SeoAuditReport
    {
        $pages = $this->queries->publishedPages();
        $inbound = $this->queries->inboundLinkCounts();
        $missingTitle = $missingDescription = $noindex = $missingTranslation = $orphans = $lowScores = [];
        $titles = [];
        $descriptions = [];

        foreach ($pages as $page) {
            $version = $page->publishedVersionId === null ? null : $this->queries->versionById($page->publishedVersionId);
            if ($version === null) {
                continue;
            }
            $translations = $this->queries->translations($page->translationGroupId);
            $seo = $this->resolver->forPage($page, $version->content, $translations)->composed;
            $meta = $this->metas->find(SeoEntityType::Page, $page->id, $page->locale);
            $item = new SeoAuditItem('page', $page->id, $page->locale, $page->title, $page->path->value);

            if ($meta?->seoTitle === null) {
                $missingTitle[] = $item;
            }
            if ($meta?->metaDescription === null) {
                $missingDescription[] = $item;
            }
            $titles[$page->locale->value][mb_strtolower($seo->title)][] = $item;
            if ($seo->description !== '') {
                $descriptions[$page->locale->value][mb_strtolower($seo->description)][] = $item;
            }
            if (! $seo->robotsIndex) {
                $noindex[] = $item;
            }
            $translated = false;
            foreach ($translations as $translation) {
                $translated = $translated || ($translation->locale !== $page->locale && $translation->status === PageStatus::Published);
            }
            if (! $translated) {
                $missingTranslation[] = $item;
            }
            if (! $page->path->isRoot() && ($inbound["{$page->locale->value}:{$page->path->value}"] ?? 0) === 0) {
                $orphans[] = $item;
            }
            if ($meta?->scoreSeo !== null && $meta->scoreSeo < self::LOW_SCORE) {
                $lowScores[] = $item;
            }
        }

        $active = $this->redirects->active();
        $engine = new RedirectEngine($active, $this->settings->siteHosts);
        $chains = [];
        foreach ($active as $rule) {
            if ($rule->matchType === RedirectMatchType::Regex) {
                continue;
            }
            $trace = $engine->trace($rule->sourcePath);
            if ($trace->loop || $trace->isChain()) {
                $chains[] = ['from' => $rule->sourcePath, 'trace' => $trace];
            }
        }

        return new SeoAuditReport(
            generatedAt: $this->clock->now(),
            publishedPages: count($pages),
            activeRedirects: count($active),
            missingTitle: $missingTitle,
            missingDescription: $missingDescription,
            duplicateTitles: self::duplicates($titles),
            duplicateDescriptions: self::duplicates($descriptions),
            noindex: $noindex,
            missingTranslation: $missingTranslation,
            orphans: $orphans,
            lowScores: $lowScores,
            redirectChains: $chains,
        );
    }

    /**
     * @param  array<string, array<string, list<SeoAuditItem>>>  $groups  idioma → texto → páginas
     * @return list<array{value: string, items: list<SeoAuditItem>}>
     */
    private static function duplicates(array $groups): array
    {
        $duplicates = [];
        foreach ($groups as $byValue) {
            foreach ($byValue as $value => $items) {
                if (count($items) > 1) {
                    $duplicates[] = ['value' => (string) $value, 'items' => $items];
                }
            }
        }

        return $duplicates;
    }
}
