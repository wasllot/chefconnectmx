<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Cms;

use App\Domain\Cms\ReservedSegments;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Prueba de contrato de `shared/cms-blocks.json` (el archivo que comparten el front y la API): tipos de bloque obligatorios,
 * segmentos reservados idénticos a los del dominio y campos con la forma esperada.
 */
final class SharedBlockCatalogTest extends TestCase
{
    private const REQUIRED_BLOCKS = [
        'Hero', 'EditorialHero', 'Statement', 'TextImage', 'RichText', 'Steps', 'Cards', 'Gallery', 'FeaturedAllies', 'Zones',
        'Occasions', 'Reviews', 'Faq', 'Trust', 'Cta', 'ImageBand', 'Embed', 'Divider',
    ];

    /** @return array<string, mixed> */
    private static function shared(): array
    {
        $path = dirname(__DIR__, 5).'/shared/cms-blocks.json';
        self::assertFileExists($path);
        $data = json_decode((string) file_get_contents($path), true);
        self::assertIsArray($data);

        return $data;
    }

    #[Test]
    public function declara_los_bloques_del_catalogo_sin_repetir(): void
    {
        $types = array_column(self::shared()['blocks'], 'type');

        $this->assertSame($types, array_values(array_unique($types)));
        foreach (self::REQUIRED_BLOCKS as $type) {
            $this->assertContains($type, $types);
        }
    }

    #[Test]
    public function los_segmentos_reservados_coinciden_con_el_dominio(): void
    {
        $shared = self::shared()['reservedSegments'];
        $domain = ReservedSegments::ALL;
        sort($shared);
        sort($domain);

        $this->assertSame($domain, $shared);
        foreach (['how-it-works', 'guarantee', 'verification', 'become-an-ally', 'faq', 'allies', 'zones', 'occasions', 'chef', 'mixologo', 'mixologist', 'sommelier'] as $segment) {
            $this->assertContains($segment, $shared);
        }
    }

    #[Test]
    public function las_rutas_editables_coinciden_con_el_dominio_y_caen_en_segmentos_reservados(): void
    {
        $shared = self::shared()['editablePaths'];
        $domain = ReservedSegments::EDITABLE_PATHS;
        sort($shared);
        sort($domain);

        $this->assertSame($domain, $shared);
        foreach ($shared as $path) {
            // Solo tiene sentido para rutas de código (primer segmento reservado).
            $this->assertTrue(ReservedSegments::isReserved(explode('/', $path)[1]), $path);
        }
    }

    #[Test]
    public function cada_bloque_tiene_etiquetas_y_campos_de_texto_enriquecido(): void
    {
        $data = self::shared();
        $this->assertSame(1, $data['contentSchema']);
        $this->assertSame(['header', 'footer', 'announcement', 'contact'], $data['globals']);
        foreach ($data['blocks'] as $block) {
            $this->assertIsString($block['label']['es']);
            $this->assertIsString($block['label']['en']);
            $this->assertIsArray($block['richText']);
        }
        $this->assertSame(524288, $data['limits']['maxBytes']);
        $this->assertSame(8, $data['limits']['maxDepth']);
        $this->assertSame(600, $data['limits']['maxNodes']);
    }
}
