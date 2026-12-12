<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Seo;

use App\Domain\Seo\RobotsAdvanced;
use App\Domain\Seo\SeoComposer;
use App\Domain\Seo\SeoEntityType;
use App\Domain\Seo\SeoMeta;
use App\Domain\Seo\SeoSettings;
use App\Domain\Seo\SeoTemplateSet;
use App\Domain\Seo\TwitterCard;
use App\Domain\Shared\Locale;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SeoComposerTest extends TestCase
{
    private const CANONICAL = 'https://chefconnectmx.com/es/zones/sayulita';

    /** @return array<string, string> */
    private static function vars(): array
    {
        return ['zone' => 'Sayulita', 'title' => 'Sayulita', 'sitename' => 'ChefConnectMX'];
    }

    #[Test]
    public function sin_metadatos_usa_la_plantilla_de_fabrica(): void
    {
        $seo = SeoComposer::compose(SeoTemplateSet::fallback(SeoEntityType::Zone, Locale::Es), null, self::vars(), '·', self::CANONICAL);

        $this->assertSame('Chefs privados en Sayulita · ChefConnectMX', $seo->title);
        $this->assertStringContainsString('verificados en Sayulita', $seo->description);
        $this->assertSame($seo->title, $seo->ogTitle);
        $this->assertSame(self::CANONICAL, $seo->canonical);
        $this->assertSame('index, follow', $seo->robotsContent());
        $this->assertSame('CollectionPage', $seo->schemaType);
        $this->assertTrue($seo->sitemapInclude);
    }

    #[Test]
    public function los_metadatos_propios_ganan_y_admiten_variables(): void
    {
        $defaults = SeoMeta::defaults(SeoEntityType::Zone, 'z1', Locale::Es);
        $meta = new SeoMeta(
            $defaults->entityType, $defaults->entityId, $defaults->locale,
            seoTitle: 'Chef en %%zone%%', metaDescription: 'Descripción propia', focusKeyphrase: 'chef sayulita', relatedKeyphrases: [],
            canonicalUrl: null, robotsIndex: false, robotsFollow: true, robotsAdvanced: new RobotsAdvanced(maxImagePreview: 'large'),
            ogTitle: null, ogDescription: 'OG propia', ogImageMediaId: 'm1', twitterCard: TwitterCard::Summary, schemaType: null,
            schemaOverrides: ['areaServed' => 'Sayulita'], breadcrumbTitle: 'Sayulita', cornerstone: true, sitemapInclude: true,
            scoreSeo: null, scoreReadability: null, analysisSnapshot: null, analyzedAt: null, updatedBy: null, updatedAt: null,
        );
        $seo = SeoComposer::compose(SeoTemplateSet::fallback(SeoEntityType::Zone, Locale::Es), $meta, self::vars(), '·', self::CANONICAL);

        $this->assertSame('Chef en Sayulita', $seo->title);
        $this->assertSame('Descripción propia', $seo->description);
        $this->assertSame('Chef en Sayulita', $seo->ogTitle);
        $this->assertSame('OG propia', $seo->ogDescription);
        $this->assertSame('noindex, follow, max-image-preview:large', $seo->robotsContent());
        $this->assertFalse($seo->sitemapInclude, 'Una página noindex nunca va al sitemap');
        $this->assertSame('CollectionPage', $seo->schemaType);
        $this->assertSame(['areaServed' => 'Sayulita'], $seo->schemaOverrides);
        $this->assertSame('m1', $seo->ogImageMediaId);
        $this->assertTrue($seo->cornerstone);
        $this->assertSame('chef sayulita', $seo->focusKeyphrase);
    }

    #[Test]
    public function las_plantillas_de_fabrica_cubren_todos_los_tipos_e_idiomas(): void
    {
        $defaults = SeoTemplateSet::defaults();

        $this->assertCount(10, $defaults);
        foreach ($defaults as $template) {
            $this->assertStringContainsString('%%', $template->titleTemplate);
        }
        $this->assertSame('ChefConnectMX', SeoSettings::defaults()->siteName);
        $this->assertSame('·', SeoSettings::defaults()->separator);
    }
}
