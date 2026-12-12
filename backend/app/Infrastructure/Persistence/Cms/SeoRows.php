<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Cms;

use App\Domain\Seo\Keyphrase;
use App\Domain\Seo\NotFound\NotFoundEntry;
use App\Domain\Seo\NotFound\NotFoundStatus;
use App\Domain\Seo\Redirects\RedirectMatchType;
use App\Domain\Seo\Redirects\RedirectOrigin;
use App\Domain\Seo\Redirects\RedirectRule;
use App\Domain\Seo\Redirects\RedirectRules;
use App\Domain\Seo\RobotsAdvanced;
use App\Domain\Seo\SeoEntityType;
use App\Domain\Seo\SeoMeta;
use App\Domain\Seo\SeoTemplateSet;
use App\Domain\Seo\TwitterCard;
use App\Domain\Shared\Locale;
use App\Infrastructure\Persistence\Support\Sql;
use DateTimeImmutable;
use stdClass;

/** Conversión entre filas de las tablas SEO (`seo_meta`, `seo_templates`, `redirects`, `not_found_log`) y el dominio. */
final class SeoRows
{
    public static function meta(stdClass $row): SeoMeta
    {
        return new SeoMeta(
            entityType: SeoEntityType::from((string) $row->entity_type),
            entityId: (string) $row->entity_id,
            locale: Locale::from((string) $row->locale),
            seoTitle: CmsRows::text($row->seo_title),
            metaDescription: CmsRows::text($row->meta_description),
            focusKeyphrase: CmsRows::text($row->focus_keyphrase),
            relatedKeyphrases: Sql::stringList($row->related_keyphrases),
            canonicalUrl: CmsRows::text($row->canonical_url),
            robotsIndex: (bool) $row->robots_index,
            robotsFollow: (bool) $row->robots_follow,
            robotsAdvanced: RobotsAdvanced::fromStored(Sql::map($row->robots_advanced) ?? []),
            ogTitle: CmsRows::text($row->og_title),
            ogDescription: CmsRows::text($row->og_description),
            ogImageMediaId: CmsRows::text($row->og_image_media_id),
            twitterCard: TwitterCard::tryFrom((string) $row->twitter_card) ?? TwitterCard::SummaryLargeImage,
            schemaType: CmsRows::text($row->schema_type),
            schemaOverrides: Sql::map($row->schema_overrides) ?? [],
            breadcrumbTitle: CmsRows::text($row->breadcrumb_title),
            cornerstone: (bool) $row->cornerstone,
            sitemapInclude: (bool) $row->sitemap_include,
            scoreSeo: $row->score_seo === null ? null : (int) $row->score_seo,
            scoreReadability: $row->score_readability === null ? null : (int) $row->score_readability,
            analysisSnapshot: $row->analysis_snapshot === null ? null : Sql::map($row->analysis_snapshot),
            analyzedAt: Sql::toDate($row->analyzed_at),
            updatedBy: CmsRows::text($row->updated_by),
            updatedAt: Sql::toDate($row->updated_at),
        );
    }

    /** @return array<string, mixed> */
    public static function metaColumns(SeoMeta $meta, DateTimeImmutable $now): array
    {
        return [
            'seo_title' => $meta->seoTitle,
            'meta_description' => $meta->metaDescription,
            'focus_keyphrase' => $meta->focusKeyphrase,
            'focus_keyphrase_norm' => $meta->focusKeyphrase === null ? null : Keyphrase::normalize($meta->focusKeyphrase),
            'related_keyphrases' => Sql::json(array_values($meta->relatedKeyphrases)),
            'canonical_url' => $meta->canonicalUrl,
            'robots_index' => $meta->robotsIndex,
            'robots_follow' => $meta->robotsFollow,
            'robots_advanced' => Sql::json($meta->robotsAdvanced->toArray()),
            'og_title' => $meta->ogTitle,
            'og_description' => $meta->ogDescription,
            'og_image_media_id' => $meta->ogImageMediaId,
            'twitter_card' => $meta->twitterCard->value,
            'schema_type' => $meta->schemaType,
            'schema_overrides' => Sql::json((object) $meta->schemaOverrides),
            'breadcrumb_title' => $meta->breadcrumbTitle,
            'cornerstone' => $meta->cornerstone,
            'sitemap_include' => $meta->sitemapInclude,
            'score_seo' => $meta->scoreSeo,
            'score_readability' => $meta->scoreReadability,
            'analysis_snapshot' => $meta->analysisSnapshot === null ? null : Sql::json((object) $meta->analysisSnapshot),
            'analyzed_at' => Sql::dateTimeOrNull($meta->analyzedAt),
            'updated_by' => $meta->updatedBy,
            'updated_at' => Sql::dateTime($meta->updatedAt ?? $now),
        ];
    }

    public static function template(stdClass $row): SeoTemplateSet
    {
        $robots = Sql::map($row->robots_default) ?? [];

        return new SeoTemplateSet(
            entityType: SeoEntityType::from((string) $row->entity_type),
            locale: Locale::from((string) $row->locale),
            titleTemplate: (string) $row->title_tpl,
            descriptionTemplate: (string) $row->description_tpl,
            ogTitleTemplate: CmsRows::text($row->og_title_tpl),
            ogDescriptionTemplate: CmsRows::text($row->og_description_tpl),
            robotsIndex: ($robots['index'] ?? true) !== false,
            robotsFollow: ($robots['follow'] ?? true) !== false,
            schemaType: CmsRows::text($row->schema_type),
            updatedBy: CmsRows::text($row->updated_by),
            updatedAt: Sql::toDate($row->updated_at),
        );
    }

    public static function redirect(stdClass $row): RedirectRule
    {
        return new RedirectRule(
            id: (string) $row->id,
            sourcePath: (string) $row->source_path,
            matchType: RedirectMatchType::from((string) $row->match_type),
            target: (string) $row->target,
            statusCode: (int) $row->status_code,
            preserveQuery: (bool) $row->preserve_query,
            isActive: (bool) $row->is_active,
            origin: RedirectOrigin::from((string) $row->origin),
            locale: $row->locale === null ? null : Locale::from((string) $row->locale),
            hits: (int) $row->hits,
            lastHitAt: Sql::toDate($row->last_hit_at),
            note: CmsRows::text($row->note),
            createdBy: CmsRows::text($row->created_by),
            createdAt: Sql::requireDate($row->created_at),
            updatedAt: Sql::requireDate($row->updated_at),
        );
    }

    /** @return array<string, mixed> */
    public static function redirectColumns(RedirectRule $rule): array
    {
        return [
            'id' => $rule->id,
            'locale' => $rule->locale !== null ? $rule->locale->value : RedirectRules::localeOf($rule->sourcePath, $rule->matchType)?->value,
            'source_path' => $rule->sourcePath,
            'source_hash' => sha1($rule->sourcePath),
            'match_type' => $rule->matchType->value,
            'target' => $rule->target,
            'status_code' => $rule->statusCode,
            'preserve_query' => $rule->preserveQuery,
            'is_active' => $rule->isActive,
            'origin' => $rule->origin->value,
            'hits' => $rule->hits,
            'last_hit_at' => Sql::dateTimeOrNull($rule->lastHitAt),
            'note' => $rule->note,
            'created_by' => $rule->createdBy,
            'created_at' => Sql::dateTime($rule->createdAt),
            'updated_at' => Sql::dateTime($rule->updatedAt),
        ];
    }

    public static function notFound(stdClass $row): NotFoundEntry
    {
        return new NotFoundEntry(
            id: (int) $row->id,
            path: (string) $row->path,
            locale: $row->locale === null ? null : Locale::tryFrom((string) $row->locale),
            referrerHost: CmsRows::text($row->referrer_host),
            hits: (int) $row->hits,
            firstSeenAt: Sql::requireDate($row->first_seen_at),
            lastSeenAt: Sql::requireDate($row->last_seen_at),
            status: NotFoundStatus::from((string) $row->status),
            redirectId: CmsRows::text($row->redirect_id),
        );
    }
}
