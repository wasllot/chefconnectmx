<?php

declare(strict_types=1);

namespace App\Application\UseCases\Seo;

use App\Application\Ports\AuditEntry;
use App\Application\Ports\AuditLog;
use App\Application\Ports\Clock;
use App\Application\Ports\Cms\CmsTransaction;
use App\Application\Ports\Cms\MediaRepository;
use App\Application\Ports\Cms\PageRepository;
use App\Application\Ports\Cms\SeoEntityDirectory;
use App\Application\Ports\Cms\SeoMetaRepository;
use App\Application\UseCases\Cms\CacheTags;
use App\Application\UseCases\Cms\CmsAccess;
use App\Application\UseCases\Cms\CmsSettings;
use App\Application\UseCases\Cms\Revalidator;
use App\Domain\Cms\CmsError;
use App\Domain\Seo\RobotsAdvanced;
use App\Domain\Seo\SeoEntityType;
use App\Domain\Seo\SeoMeta;
use App\Domain\Seo\SeoMetaRules;
use App\Domain\Seo\TwitterCard;
use App\Domain\Shared\Err;
use App\Domain\Shared\Result;

/**
 * Guarda los metadatos SEO de una página o entidad en un idioma (§3.5.1). Valida canonical (de este sitio), directivas de
 * robots, tipo de schema, imagen para compartir (un medio de imagen), frases clave y puntajes; una página `noindex` sale del
 * sitemap. Audita y avisa al front.
 */
final class SaveSeoMeta
{
    /** Longitud máxima de cada texto (como las columnas). */
    private const LIMITS = [
        'seoTitle' => 160, 'metaDescription' => 320, 'focusKeyphrase' => 100, 'ogTitle' => 160, 'ogDescription' => 320, 'breadcrumbTitle' => 120,
    ];

    public function __construct(
        private readonly SeoMetaRepository $metas,
        private readonly SeoEntityDirectory $directory,
        private readonly MediaRepository $media,
        private readonly PageRepository $pages,
        private readonly CmsTransaction $transaction,
        private readonly Revalidator $revalidator,
        private readonly Clock $clock,
        private readonly AuditLog $audit,
        private readonly CmsSettings $settings,
    ) {}

    /** @return Result<SeoMeta> */
    public function execute(SaveSeoMetaInput $input): Result
    {
        $allowed = CmsAccess::requireEditor($input->actor);
        if ($allowed->isErr()) {
            return $allowed;
        }
        if ($this->directory->label($input->entityType, $input->entityId, $input->locale) === null) {
            return CmsError::notFound('No existe esa página o entidad');
        }
        $current = $this->metas->find($input->entityType, $input->entityId, $input->locale)
            ?? SeoMeta::defaults($input->entityType, $input->entityId, $input->locale);
        $meta = $this->merge($current, $input);
        if ($meta instanceof Err) {
            return $meta;
        }

        $this->transaction->run(function () use ($meta, $input): void {
            $this->metas->save($meta);
            $usageId = "{$input->entityType->value}:{$input->entityId}:{$input->locale->value}";
            $this->media->replaceUsages('seo', $usageId, $meta->ogImageMediaId === null ? [] : [$meta->ogImageMediaId]);
            $this->audit->record(new AuditEntry($input->actor->userId, 'seo.meta.updated', 'seo_meta', $usageId, [
                'changed' => array_keys($input->changes),
            ]));
        });

        $page = $input->entityType === SeoEntityType::Page ? $this->pages->find($input->entityId) : null;
        if ($page !== null && $page->isPublished()) {
            $this->revalidator->page($page);
        } elseif ($input->entityType !== SeoEntityType::Page) {
            $this->revalidator->tags([CacheTags::entity($input->entityType, $input->entityId), CacheTags::SITEMAP]);
        }

        return Result::ok($meta);
    }

    private function merge(SeoMeta $current, SaveSeoMetaInput $input): SeoMeta|Err
    {
        $changes = $input->changes;
        $has = static fn (string $key): bool => array_key_exists($key, $changes);

        $texts = [];
        foreach (self::LIMITS as $key => $max) {
            $value = $has($key) ? SeoMetaRules::optionalText(is_string($changes[$key]) ? $changes[$key] : null) : $current->{$key};
            if ($value !== null && mb_strlen($value) > $max) {
                return CmsError::invalid($key, "Hasta {$max} caracteres", 'too_long');
            }
            $texts[$key] = $value;
        }

        $canonical = $current->canonicalUrl;
        if ($has('canonicalUrl')) {
            $result = SeoMetaRules::canonical(is_string($changes['canonicalUrl']) ? $changes['canonicalUrl'] : null, $this->settings->siteHosts);
            if ($result->isErr()) {
                return $result;
            }
            $canonical = $result->value();
        }
        $related = $current->relatedKeyphrases;
        if ($has('relatedKeyphrases')) {
            $list = is_array($changes['relatedKeyphrases']) ? array_values(array_map('strval', array_filter($changes['relatedKeyphrases'], 'is_string'))) : [];
            foreach ($list as $phrase) {
                if (mb_strlen($phrase) > 100) {
                    return CmsError::invalid('relatedKeyphrases', 'Cada frase clave tiene hasta 100 caracteres', 'too_long');
                }
            }
            $result = SeoMetaRules::relatedKeyphrases($list);
            if ($result->isErr()) {
                return $result;
            }
            $related = $result->value();
        }
        $robotsAdvanced = $current->robotsAdvanced;
        if ($has('robotsAdvanced')) {
            $result = RobotsAdvanced::fromArray(is_array($changes['robotsAdvanced']) ? $changes['robotsAdvanced'] : []);
            if ($result->isErr()) {
                return $result;
            }
            $robotsAdvanced = $result->value();
        }
        $twitterCard = $current->twitterCard;
        if ($has('twitterCard')) {
            $twitterCard = TwitterCard::tryFrom(is_string($changes['twitterCard']) ? $changes['twitterCard'] : '');
            if ($twitterCard === null) {
                return CmsError::invalid('twitterCard', 'Tarjeta no válida (summary o summary_large_image)', 'invalid_twitter_card');
            }
        }
        $schemaType = $current->schemaType;
        if ($has('schemaType')) {
            $result = SeoMetaRules::schemaType(is_string($changes['schemaType']) ? $changes['schemaType'] : null);
            if ($result->isErr()) {
                return $result;
            }
            $schemaType = $result->value();
        }
        $schemaOverrides = $current->schemaOverrides;
        if ($has('schemaOverrides')) {
            $result = SeoMetaRules::boundedObject(is_array($changes['schemaOverrides']) ? $changes['schemaOverrides'] : [], 'schemaOverrides', SeoMetaRules::MAX_SCHEMA_OVERRIDES_BYTES);
            if ($result->isErr()) {
                return $result;
            }
            $schemaOverrides = $result->value();
        }
        $snapshot = $current->analysisSnapshot;
        if ($has('analysisSnapshot')) {
            $snapshot = null;
            if (is_array($changes['analysisSnapshot'])) {
                $result = SeoMetaRules::boundedObject($changes['analysisSnapshot'], 'analysisSnapshot', SeoMetaRules::MAX_SNAPSHOT_BYTES);
                if ($result->isErr()) {
                    return $result;
                }
                $snapshot = $result->value();
            }
        }
        $scores = ['scoreSeo' => $current->scoreSeo, 'scoreReadability' => $current->scoreReadability];
        foreach (array_keys($scores) as $key) {
            if ($has($key)) {
                $result = SeoMetaRules::score(is_int($changes[$key]) ? $changes[$key] : null, $key);
                if ($result->isErr()) {
                    return $result;
                }
                $scores[$key] = $result->value();
            }
        }
        $ogImage = $current->ogImageMediaId;
        if ($has('ogImageMediaId')) {
            $ogImage = is_string($changes['ogImageMediaId']) && $changes['ogImageMediaId'] !== '' ? $changes['ogImageMediaId'] : null;
            $asset = $ogImage === null ? null : $this->media->find($ogImage);
            if ($ogImage !== null && ($asset === null || ! $asset->isImage())) {
                return CmsError::invalid('ogImageMediaId', 'La imagen para compartir debe ser una imagen de la biblioteca', 'unknown_media');
            }
        }
        $flag = static fn (string $key, bool $fallback): bool => $has($key) && is_bool($changes[$key]) ? $changes[$key] : $fallback;
        $robotsIndex = $flag('robotsIndex', $current->robotsIndex);
        $analyzed = $has('scoreSeo') || $has('scoreReadability') || $has('analysisSnapshot');

        return new SeoMeta(
            entityType: $current->entityType,
            entityId: $current->entityId,
            locale: $current->locale,
            seoTitle: $texts['seoTitle'],
            metaDescription: $texts['metaDescription'],
            focusKeyphrase: $texts['focusKeyphrase'],
            relatedKeyphrases: $related,
            canonicalUrl: $canonical,
            robotsIndex: $robotsIndex,
            robotsFollow: $flag('robotsFollow', $current->robotsFollow),
            robotsAdvanced: $robotsAdvanced,
            ogTitle: $texts['ogTitle'],
            ogDescription: $texts['ogDescription'],
            ogImageMediaId: $ogImage,
            twitterCard: $twitterCard,
            schemaType: $schemaType,
            schemaOverrides: $schemaOverrides,
            breadcrumbTitle: $texts['breadcrumbTitle'],
            cornerstone: $flag('cornerstone', $current->cornerstone),
            sitemapInclude: $robotsIndex && $flag('sitemapInclude', $current->sitemapInclude),
            scoreSeo: $scores['scoreSeo'],
            scoreReadability: $scores['scoreReadability'],
            analysisSnapshot: $snapshot,
            analyzedAt: $analyzed ? $this->clock->now() : $current->analyzedAt,
            updatedBy: $input->actor->userId,
            updatedAt: $this->clock->now(),
        );
    }
}
