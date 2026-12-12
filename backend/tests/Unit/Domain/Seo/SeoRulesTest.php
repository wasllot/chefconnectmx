<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Seo;

use App\Domain\Seo\Keyphrase;
use App\Domain\Seo\NotFound\NotFoundFilter;
use App\Domain\Seo\RobotsAdvanced;
use App\Domain\Seo\SeoMetaRules;
use App\Domain\Seo\SeoSettings;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Reglas sueltas del módulo SEO: frase clave, canonical, robots, ajustes del sitio y filtro de 404. */
final class SeoRulesTest extends TestCase
{
    #[Test]
    public function la_frase_clave_se_compara_sin_mayusculas_acentos_ni_puntuacion(): void
    {
        $this->assertSame('chef privado en sayulita', Keyphrase::normalize('  ¡Chef  PRIVADO en Sayulitá! '));
        // La ñ es una letra distinta en español: se conserva.
        $this->assertSame('caña de azucar', Keyphrase::normalize('Caña de azúcar'));
    }

    #[Test]
    public function el_canonical_debe_ser_absoluto_y_de_este_sitio(): void
    {
        $hosts = ['chefconnectmx.com'];

        $this->assertNull(SeoMetaRules::canonical('', $hosts)->unwrap());
        $this->assertSame('https://chefconnectmx.com/es/x', SeoMetaRules::canonical('https://chefconnectmx.com/es/x', $hosts)->unwrap());
        $this->assertSame('invalid_canonical', SeoMetaRules::canonical('https://otro.com/x', $hosts)->error()->details['reason']);
        $this->assertTrue(SeoMetaRules::canonical('/es/x', $hosts)->isErr());
        $this->assertTrue(SeoMetaRules::canonical('javascript:alert(1)', $hosts)->isErr());
    }

    #[Test]
    public function valida_schema_frases_relacionadas_y_puntajes(): void
    {
        $this->assertSame('FAQPage', SeoMetaRules::schemaType('FAQPage')->unwrap());
        $this->assertTrue(SeoMetaRules::schemaType('Product')->isErr());
        $this->assertSame(['a', 'b'], SeoMetaRules::relatedKeyphrases([' a ', 'b', 'a', ''])->unwrap());
        $this->assertTrue(SeoMetaRules::relatedKeyphrases(['a', 'b', 'c', 'd', 'e'])->isErr());
        $this->assertTrue(SeoMetaRules::score(101, 'scoreSeo')->isErr());
        $this->assertTrue(SeoMetaRules::boundedObject(['x'], 'schemaOverrides', 100)->isErr());
    }

    #[Test]
    public function las_directivas_avanzadas_de_robots(): void
    {
        $robots = RobotsAdvanced::fromArray(['noarchive' => true, 'maxSnippet' => -1, 'maxImagePreview' => 'large'])->unwrap();

        $this->assertSame(['noarchive', 'max-snippet:-1', 'max-image-preview:large'], $robots->directives());
        $this->assertTrue(RobotsAdvanced::fromArray(['noindex' => true])->isErr());
        $this->assertTrue(RobotsAdvanced::fromArray(['maxImagePreview' => 'huge'])->isErr());
        $this->assertTrue(RobotsAdvanced::fromArray(['nosnippet' => 'sí'])->isErr());
    }

    #[Test]
    public function los_ajustes_del_sitio_se_validan_por_clave(): void
    {
        $settings = SeoSettings::defaults()->apply([
            'siteName' => 'ChefConnectMX',
            'separator' => '|',
            'organization' => ['sameAs' => ['https://instagram.com/chefconnectmx'], 'phone' => '+52 322 000 0000'],
            'verification' => ['google' => 'abc123'],
        ])->unwrap();

        $this->assertSame('|', $settings->separator);
        $this->assertSame(['https://instagram.com/chefconnectmx'], $settings->organization['sameAs']);
        $this->assertSame('ChefConnectMX', $settings->organization['name']);
        $this->assertTrue(SeoSettings::defaults()->apply(['siteName' => ''])->isErr());
        $this->assertTrue(SeoSettings::defaults()->apply(['otra' => 1])->isErr());
        $this->assertTrue(SeoSettings::defaults()->apply(['organization' => ['sameAs' => ['http://x.com']]])->isErr());
        $this->assertTrue(SeoSettings::defaults()->apply(['verification' => ['google' => '"><script>']])->isErr());
        $this->assertSame('|', SeoSettings::fromStored($settings->toMap())->separator);
    }

    #[Test]
    public function el_registro_de_404_ignora_sondeos_de_bots(): void
    {
        foreach (['/wp-login.php', '/wp-admin/x', '/.env', '/xmlrpc.php', '/vendor/phpunit', '/index.php', '/backup.zip', '/_next/static/x.js'] as $path) {
            $this->assertTrue(NotFoundFilter::shouldIgnore(NotFoundFilter::normalize($path)), $path);
        }
        foreach (['/our-chefs', '/es/nosotros-viejo', '/blog/receta'] as $path) {
            $this->assertFalse(NotFoundFilter::shouldIgnore(NotFoundFilter::normalize($path)), $path);
        }
        $this->assertSame('/our-chefs', NotFoundFilter::normalize('/Our-Chefs/?utm_source=x'));
        $this->assertSame('www.google.com', NotFoundFilter::referrerHost('https://www.google.com/search?q=chef'));
        $this->assertNull(NotFoundFilter::referrerHost(''));
    }
}
