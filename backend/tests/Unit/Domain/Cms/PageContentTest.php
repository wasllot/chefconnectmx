<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Cms;

use App\Domain\Cms\ContentLink;
use App\Domain\Cms\PageContent;
use App\Domain\Cms\StringSite;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PageContentTest extends TestCase
{
    private static function content(): PageContent
    {
        return PageContent::fromArray(ContentValidatorTest::envelope([
            ['type' => 'Hero', 'props' => [
                'id' => 'Hero-1',
                'heading' => 'Chefs privados en tu villa',
                'background' => 'night',
                'image' => ['mediaId' => 'media-1', 'alt' => 'Mesa servida'],
                'ctaHref' => '/allies',
            ]],
            ['type' => 'Cards', 'props' => [
                'id' => 'Cards-1',
                'items' => [
                    ['type' => 'RichText', 'props' => ['id' => 'RT-1', 'body' => '<p>Cocinamos en tu casa con ingredientes locales de la bahía y del mercado de Bucerías. <a href="/es/zones/sayulita" rel="nofollow">Sayulita</a></p>']],
                ],
                'photo' => ['mediaId' => 'media-2'],
            ]],
            ['type' => 'Faq', 'props' => ['id' => 'Faq-1', 'blockId' => 'bloque-1', 'items' => [['question' => '¿Cuánto cuesta?', 'answer' => 'Desde 1,250 por persona.']]]],
        ], ['Cards-1:col' => [['type' => 'Hero', 'props' => ['id' => 'Hero-2', 'image' => ['mediaId' => 'media-1']]]]]));
    }

    #[Test]
    public function encuentra_los_medios_y_bloques_referidos_sin_repetir(): void
    {
        $this->assertSame(['media-1', 'media-2'], self::content()->mediaIds());
        $this->assertSame(['bloque-1'], self::content()->blockIds());
    }

    #[Test]
    public function extrae_los_enlaces_de_propiedades_y_del_html(): void
    {
        $links = self::content()->links();

        $this->assertSame(['/allies', '/es/zones/sayulita'], array_map(static fn (ContentLink $l): string => $l->href, $links));
        $this->assertSame('Sayulita', $links[1]->anchorText);
        $this->assertTrue($links[1]->isNofollow());
    }

    #[Test]
    public function cuenta_las_palabras_de_la_prosa_sin_valores_tecnicos(): void
    {
        // Título raíz (1), héroe (5), alt (2), texto enriquecido con su enlace (16), pregunta (2) y respuesta (4); no cuenta "night",
        // ids ni URLs.
        $this->assertSame(30, self::content()->wordCount());
    }

    #[Test]
    public function el_resumen_es_el_primer_parrafo_de_prosa(): void
    {
        $excerpt = self::content()->excerpt(60);

        $this->assertStringStartsWith('Cocinamos en tu casa con ingredientes locales', $excerpt);
        $this->assertStringEndsWith('…', $excerpt);
        $this->assertLessThanOrEqual(60, mb_strlen($excerpt));
    }

    #[Test]
    public function transforma_los_textos_respetando_slots_y_zonas(): void
    {
        $sites = [];
        $upper = self::content()->mapStrings(static function (string $value, StringSite $site) use (&$sites): string {
            $sites[] = "{$site->blockType}:{$site->fieldPath}";

            return $site->key === 'heading' ? mb_strtoupper($value) : $value;
        });

        $this->assertContains('RichText:body', $sites);
        $this->assertContains('Faq:items[].answer', $sites);
        $this->assertContains('root:title', $sites);
        $this->assertSame('CHEFS PRIVADOS EN TU VILLA', $upper->components()[0]['props']['heading']);
    }

    #[Test]
    public function la_huella_es_estable_y_los_objetos_vacios_salen_como_objetos(): void
    {
        $this->assertSame(self::content()->sha1(), self::content()->sha1());
        $blank = PageContent::blank('Nueva', '0.24.2');

        $this->assertSame('{"schema":1,"puck":{"root":{"props":{"title":"Nueva"}},"content":[],"zones":{}},"editor":{"puck":"0.24.2"}}', $blank->toJson());
        $this->assertSame('Nueva', $blank->title());
    }
}
