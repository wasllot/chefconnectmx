<?php

declare(strict_types=1);

namespace App\Domain\Seo;

use App\Domain\Shared\Locale;
use DateTimeImmutable;

/**
 * Metadatos SEO de una página o entidad en un idioma (tabla `seo_meta`, §3.5.1). Los textos vacíos (`null`) significan "usar la
 * plantilla del tipo"; admiten variables (`%%title%%`, `%%sitename%%`…).
 */
final readonly class SeoMeta
{
    /**
     * @param  list<string>  $relatedKeyphrases
     * @param  array<string, mixed>  $schemaOverrides
     * @param  array<string, mixed>|null  $analysisSnapshot
     */
    public function __construct(
        public SeoEntityType $entityType,
        public string $entityId,
        public Locale $locale,
        public ?string $seoTitle,
        public ?string $metaDescription,
        public ?string $focusKeyphrase,
        public array $relatedKeyphrases,
        public ?string $canonicalUrl,
        public bool $robotsIndex,
        public bool $robotsFollow,
        public RobotsAdvanced $robotsAdvanced,
        public ?string $ogTitle,
        public ?string $ogDescription,
        public ?string $ogImageMediaId,
        public TwitterCard $twitterCard,
        public ?string $schemaType,
        public array $schemaOverrides,
        public ?string $breadcrumbTitle,
        public bool $cornerstone,
        public bool $sitemapInclude,
        public ?int $scoreSeo,
        public ?int $scoreReadability,
        public ?array $analysisSnapshot,
        public ?DateTimeImmutable $analyzedAt,
        public ?string $updatedBy,
        public ?DateTimeImmutable $updatedAt,
    ) {}

    /** Metadatos vacíos: todo sale de la plantilla; indexable y en el sitemap. */
    public static function defaults(SeoEntityType $type, string $entityId, Locale $locale): self
    {
        return new self(
            entityType: $type,
            entityId: $entityId,
            locale: $locale,
            seoTitle: null,
            metaDescription: null,
            focusKeyphrase: null,
            relatedKeyphrases: [],
            canonicalUrl: null,
            robotsIndex: true,
            robotsFollow: true,
            robotsAdvanced: new RobotsAdvanced,
            ogTitle: null,
            ogDescription: null,
            ogImageMediaId: null,
            twitterCard: TwitterCard::SummaryLargeImage,
            schemaType: null,
            schemaOverrides: [],
            breadcrumbTitle: null,
            cornerstone: false,
            sitemapInclude: true,
            scoreSeo: null,
            scoreReadability: null,
            analysisSnapshot: null,
            analyzedAt: null,
            updatedBy: null,
            updatedAt: null,
        );
    }
}
