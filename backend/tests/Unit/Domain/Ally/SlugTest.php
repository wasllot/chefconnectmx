<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Ally;

use App\Domain\Ally\Slug;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SlugTest extends TestCase
{
    // ---- slugify ----

    #[Test]
    public function slugify_quita_acentos_y_signos_y_usa_guiones(): void
    {
        $this->assertSame('maria-jose-ortega', Slug::slugify('María José Ortega'));
        $this->assertSame('chef-nandu-el-mar', Slug::slugify('  Chef  Ñandú — "El Mar"  '));
    }

    #[Test]
    public function slugify_siempre_produce_un_slug_valido_para_la_base_de_datos(): void
    {
        foreach (['', '???', 'A', str_repeat('x', 200), '日本語'] as $name) {
            $this->assertMatchesRegularExpression('/^[a-z0-9]+(-[a-z0-9]+)*$/', Slug::slugify($name));
        }
        $this->assertLessThanOrEqual(60, strlen(Slug::slugify(str_repeat('x', 200))));
    }

    #[Test]
    public function slugify_vacio_o_sin_letras_da_aliado(): void
    {
        $this->assertSame('aliado', Slug::slugify(''));
        $this->assertSame('aliado', Slug::slugify('???'));
        $this->assertSame('aliado', Slug::slugify('日本語'));
    }

    #[Test]
    public function slugify_cortado_a_60_no_termina_en_guion(): void
    {
        // 59 letras + espacio + más texto: el corte cae justo después del guion
        $slug = Slug::slugify(str_repeat('a', 59).' bbb');

        $this->assertSame(str_repeat('a', 59), $slug);
        $this->assertSame(60, strlen(Slug::slugify(str_repeat('a', 80))));
    }

    #[Test]
    public function slugify_descompone_igual_que_unicode_nfd(): void
    {
        $this->assertSame('aeiou-aeiou-nn-cc', Slug::slugify('ÁÉÍÓÚ áéíóú Ññ Çç'));
        $this->assertSame('uber-stra-e', Slug::slugify('Über Straße')); // ß no se descompone: se trata como símbolo
        $this->assertSame('ha-noi-viet-nam', Slug::slugify('Hà Nội — Việt Nam')); // vocales con marcas apiladas
        // Texto ya descompuesto (e + U+0301): se quitan las marcas combinantes
        $this->assertSame('jose-maria', Slug::slugify("Jose\u{0301} Mari\u{0301}a"));
        // Signo Kelvin y Ångström se descomponen en K y A
        $this->assertSame('kelvin-angstrom', Slug::slugify("\u{212A}elvin \u{212B}ngstrom"));
    }

    #[Test]
    public function slugify_conserva_digitos_y_colapsa_separadores(): void
    {
        $this->assertSame('cena-2-1-gourmet', Slug::slugify('Cena 2 / 1 -- Gourmet!!'));
        $this->assertSame('x', Slug::slugify('---x---'));
    }

    // ---- unique ----

    #[Test]
    public function unique_agrega_un_sufijo_numerico_si_el_slug_ya_existe(): void
    {
        $taken = ['ana-lopez' => true, 'ana-lopez-2' => true];
        $isTaken = static fn (string $slug): bool => isset($taken[$slug]);

        $this->assertSame('ana-lopez-3', Slug::unique('Ana López', $isTaken));
        $this->assertSame('luis-perez', Slug::unique('Luis Pérez', $isTaken));
    }

    #[Test]
    public function unique_recurre_a_la_hora_actual_tras_agotar_los_intentos(): void
    {
        $slug = Slug::unique('Ana', static fn (string $slug): bool => true);

        $this->assertMatchesRegularExpression('/^ana-\d{13,}$/', $slug);
    }
}
