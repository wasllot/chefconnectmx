<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Shared;

use App\Domain\Shared\Locale;
use App\Domain\Shared\LocalizedText;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class LocalizedTextTest extends TestCase
{
    #[Test]
    public function elige_el_texto_del_idioma_pedido(): void
    {
        $text = new LocalizedText('Hola', 'Hello');

        $this->assertSame('Hola', $text->pick(Locale::Es));
        $this->assertSame('Hello', $text->pick(Locale::En));
    }

    #[Test]
    public function si_falta_el_idioma_pedido_cae_al_otro(): void
    {
        $this->assertSame('Hello', (new LocalizedText('', 'Hello'))->pick(Locale::Es));
        $this->assertSame('Hola', (new LocalizedText('Hola', "  \t\n"))->pick(Locale::En));
        // Espacios Unicode (NBSP, ideográfico) también cuentan como vacío, como el trim() de JavaScript.
        $this->assertSame('Hello', (new LocalizedText("\u{00A0}\u{3000}", 'Hello'))->pick(Locale::Es));
    }

    #[Test]
    public function si_ambos_estan_vacios_devuelve_el_del_otro_idioma_aunque_sea_vacio(): void
    {
        $this->assertSame('', (new LocalizedText('', ''))->pick(Locale::Es));
    }

    #[Test]
    public function get_devuelve_el_texto_guardado_y_se_serializa_con_un_campo_por_idioma(): void
    {
        $text = new LocalizedText('Hola', '');

        $this->assertSame('', $text->get(Locale::En));
        $this->assertSame('{"es":"Hola","en":""}', json_encode($text));
        $this->assertSame(['es' => 'Hola', 'en' => ''], $text->toArray());
    }

    #[Test]
    public function el_idioma_por_defecto_es_espanol_y_valida_codigos(): void
    {
        $this->assertSame(Locale::Es, Locale::default());
        $this->assertTrue(Locale::isValid('en'));
        $this->assertFalse(Locale::isValid('fr'));
        $this->assertFalse(Locale::isValid(null));
        $this->assertFalse(Locale::isValid(1));
        $this->assertSame(Locale::En, Locale::Es->other());
        $this->assertSame(Locale::Es, Locale::En->other());
    }
}
