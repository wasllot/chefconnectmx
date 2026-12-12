<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Cms;

use App\Domain\Cms\Media\MediaRules;
use App\Domain\Cms\Media\MediaType;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class MediaRulesTest extends TestCase
{
    #[Test]
    public function detecta_el_tipo_por_la_firma_real(): void
    {
        $this->assertSame(MediaType::Jpeg, MediaType::detect("\xFF\xD8\xFF\xE0rest"));
        $this->assertSame(MediaType::Png, MediaType::detect("\x89PNG\r\n\x1A\nrest"));
        $this->assertSame(MediaType::Webp, MediaType::detect('RIFF0000WEBPVP8 '));
        $this->assertSame(MediaType::Avif, MediaType::detect("\x00\x00\x00\x20ftypavif\x00\x00\x00\x00avifmif1"));
        $this->assertSame(MediaType::Avif, MediaType::detect("\x00\x00\x00\x1cftypmif1\x00\x00\x00\x00mif1avif"));
        $this->assertSame(MediaType::Pdf, MediaType::detect('%PDF-1.7'));
        $this->assertNull(MediaType::detect('GIF89a......'));
        $this->assertNull(MediaType::detect("\x00\x00\x00\x20ftypheic\x00\x00\x00\x00heicmif1"));
        $this->assertNull(MediaType::detect('<svg xmlns="http://www.w3.org/2000/svg"></svg>'));
    }

    #[Test]
    public function reconoce_svg_aunque_lleve_bom_o_declaracion_xml(): void
    {
        $this->assertTrue(MediaType::looksLikeSvg("\xEF\xBB\xBF<?xml version=\"1.0\"?><svg/>"));
        $this->assertTrue(MediaType::looksLikeSvg('  <svg onload="alert(1)"></svg>'));
        $this->assertFalse(MediaType::looksLikeSvg("\x89PNG\r\n\x1A\n"));
    }

    #[Test]
    public function los_derivados_nunca_amplian_e_incluyen_el_ancho_original(): void
    {
        $this->assertSame([640, 1024, 1600, 2400], MediaRules::variantWidths(4000));
        $this->assertSame([640, 1024, 1600, 2400], MediaRules::variantWidths(2400));
        $this->assertSame([640, 1024, 1600, 2000], MediaRules::variantWidths(2000));
        $this->assertSame([500], MediaRules::variantWidths(500));
        $this->assertSame([], MediaRules::variantWidths(0));
    }

    #[Test]
    public function valida_punto_focal_y_nombres(): void
    {
        $this->assertSame(0, MediaRules::focal(0, 'focalX')->unwrap());
        $this->assertTrue(MediaRules::focal(101, 'focalX')->isErr());
        $this->assertSame('Portada', MediaRules::folderName('  Portada ')->unwrap());
        $this->assertTrue(MediaRules::folderName('a/b')->isErr());
        $this->assertSame('foto.jpg', MediaRules::displayName('C:\\fakepath\\foto.jpg'));
    }
}
