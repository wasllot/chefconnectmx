<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Cms;

use App\Domain\Cms\PagePath;
use App\Domain\Cms\ReservedSegments;
use App\Domain\Shared\Locale;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PagePathTest extends TestCase
{
    #[Test]
    public function normaliza_minusculas_barras_y_barra_final(): void
    {
        $this->assertSame('/nosotros', PagePath::parse('Nosotros/')->unwrap()->value);
        $this->assertSame('/guias/sayulita', PagePath::parse('//guias///sayulita/')->unwrap()->value);
        $this->assertSame('/', PagePath::parse('/')->unwrap()->value);
        $this->assertSame('/', PagePath::parse('  /  ')->unwrap()->value);
    }

    #[Test]
    public function la_normalizacion_tolerante_quita_query_y_fragmento(): void
    {
        $this->assertSame('/nosotros', PagePath::normalize('/Nosotros/?a=1#x'));
        $this->assertSame('/', PagePath::normalize(''));
    }

    /** @return array<string, array{string}> */
    public static function invalidPaths(): array
    {
        return [
            'vacía' => [''],
            'con query' => ['/nosotros?x=1'],
            'con acentos' => ['/sobre-nosotrós'],
            'con espacios' => ['/sobre nosotros'],
            'guion al inicio' => ['/-nosotros'],
            'guiones dobles' => ['/sobre--nosotros'],
            'cinco niveles' => ['/a/b/c/d/e'],
            'punto' => ['/robots.txt'],
        ];
    }

    #[Test]
    #[DataProvider('invalidPaths')]
    public function rechaza_rutas_mal_formadas(string $raw): void
    {
        $result = PagePath::parse($raw);

        $this->assertTrue($result->isErr());
        $this->assertSame('validation_failed', $result->error()->errorCode->value);
        $this->assertArrayHasKey('path', $result->error()->details['fields']);
    }

    /** @return array<string, array{string}> */
    public static function reserved(): array
    {
        return array_combine(ReservedSegments::ALL, array_map(static fn (string $s): array => [$s], ReservedSegments::ALL));
    }

    #[Test]
    #[DataProvider('reserved')]
    public function el_primer_segmento_no_puede_estar_reservado(string $segment): void
    {
        if (preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $segment) !== 1) {
            // `_next` ni siquiera pasa el formato de segmento.
            $this->assertTrue(PagePath::parse("/{$segment}")->isErr());

            return;
        }
        $result = PagePath::parse("/{$segment}/algo");

        $this->assertTrue($result->isErr());
        $this->assertSame('reserved_path', $result->error()->details['reason']);
        $this->assertSame($segment, $result->error()->details['segment']);
    }

    #[Test]
    public function las_paginas_en_codigo_editables_se_permiten_solo_en_su_ruta_exacta(): void
    {
        foreach (ReservedSegments::EDITABLE_PATHS as $path) {
            $this->assertSame($path, PagePath::parse($path)->unwrap()->value, $path);
            $this->assertSame($path, PagePath::parse(strtoupper($path).'/')->unwrap()->value, $path);

            $deeper = PagePath::parse("{$path}/otra");
            $this->assertTrue($deeper->isErr(), $path);
            $this->assertSame('reserved_path', $deeper->error()->details['reason']);
        }
        $this->assertSame('reserved_path', PagePath::parse('/legal/cookies')->error()->details['reason']);
        // Una lista propia (configuración) manda sobre la de fábrica.
        $this->assertTrue(PagePath::parse('/faq', null, [])->isErr());
    }

    #[Test]
    public function los_segmentos_reservados_solo_cuentan_en_primer_lugar(): void
    {
        $this->assertSame('/guias/chef', PagePath::parse('/guias/chef')->unwrap()->value);
    }

    #[Test]
    public function arma_la_ruta_publica_con_prefijo_de_idioma(): void
    {
        $this->assertSame('/es', PagePath::root()->localized(Locale::Es));
        $this->assertSame('/en/about-us', PagePath::parse('/about-us')->unwrap()->localized(Locale::En));
        $this->assertSame(['guias', 'sayulita'], PagePath::parse('/guias/sayulita')->unwrap()->segments());
    }
}
