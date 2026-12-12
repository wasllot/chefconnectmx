<?php

declare(strict_types=1);

namespace App\Application\UseCases\Seo;

use App\Application\Actor;
use App\Domain\Seo\SeoEntityType;
use App\Domain\Shared\Locale;

/**
 * `PUT /admin/seo/meta/{entityType}/{entityId}?locale=`: solo las claves presentes cambian (las demás conservan su valor o el
 * de fábrica). Claves: `seoTitle`, `metaDescription`, `focusKeyphrase`, `relatedKeyphrases`, `canonicalUrl`, `robotsIndex`,
 * `robotsFollow`, `robotsAdvanced`, `ogTitle`, `ogDescription`, `ogImageMediaId`, `twitterCard`, `schemaType`,
 * `schemaOverrides`, `breadcrumbTitle`, `cornerstone`, `sitemapInclude`, `scoreSeo`, `scoreReadability`, `analysisSnapshot`.
 */
final readonly class SaveSeoMetaInput
{
    /** @param  array<string, mixed>  $changes */
    public function __construct(
        public Actor $actor,
        public SeoEntityType $entityType,
        public string $entityId,
        public Locale $locale,
        public array $changes,
    ) {}
}
