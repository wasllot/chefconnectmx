<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Uploads;

use App\Application\Uploads\UploadedFile;
use App\Application\Uploads\UploadValidator;
use App\Application\Uploads\ValidatedUpload;
use App\Domain\Shared\ErrorCode;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class UploadValidatorTest extends TestCase
{
    private const PDF = [0x25, 0x50, 0x44, 0x46, 0x2D];

    private const PNG = [0x89, 0x50, 0x4E, 0x47, 0x0D, 0x0A];

    private const JPEG = [0xFF, 0xD8, 0xFF, 0xE0];

    private const WEBP = [0x52, 0x49, 0x46, 0x46, 0, 0, 0, 0, 0x57, 0x45, 0x42, 0x50, 0x56];

    /**
     * Un archivo con esos primeros bytes, completado con ceros hasta `$size` (por defecto, solo los bytes dados).
     *
     * @param  list<int>  $bytes
     */
    private static function file(array $bytes, ?int $size = null): UploadedFile
    {
        $size ??= count($bytes);
        $data = substr(pack('C*', ...$bytes).str_repeat("\0", max(0, $size - count($bytes))), 0, $size);

        return new UploadedFile('x', 'lo-que-diga-el-navegador', $data);
    }

    #[Test]
    public function detecta_el_tipo_real_por_los_primeros_bytes_sin_confiar_en_lo_que_declara_el_navegador(): void
    {
        $this->assertEquals(
            new ValidatedUpload('application/pdf', 'pdf'),
            UploadValidator::validate(self::file(self::PDF))->unwrap(),
        );
        $this->assertSame('png', UploadValidator::validate(self::file(self::PNG))->unwrap()->extension);
        $this->assertEquals(new ValidatedUpload('image/jpeg', 'jpg'), UploadValidator::validate(self::file(self::JPEG))->unwrap());
        $this->assertEquals(new ValidatedUpload('image/webp', 'webp'), UploadValidator::validate(self::file(self::WEBP))->unwrap());
    }

    #[Test]
    public function el_content_type_declarado_no_cuenta(): void
    {
        $png = new UploadedFile('foto.pdf', 'application/pdf', pack('C*', ...self::PNG));

        $this->assertSame('image/png', UploadValidator::validate($png)->unwrap()->contentType);
    }

    #[Test]
    public function rechaza_ejecutables_scripts_y_archivos_disfrazados(): void
    {
        // .exe
        $this->assertTrue(UploadValidator::validate(self::file([0x4D, 0x5A, 0x90, 0x00]))->isErr());
        $this->assertTrue(UploadValidator::validate(new UploadedFile('x', 'image/png', '<script>alert(1)</script>'))->isErr());
        // RIFF que no es WebP
        $this->assertTrue(UploadValidator::validate(self::file([0x52, 0x49, 0x46, 0x46, 0, 0, 0, 0, 0x41, 0x56, 0x49, 0x20, 0]))->isErr());

        $result = UploadValidator::validate(self::file([0x4D, 0x5A, 0x90, 0x00]));
        $this->assertSame(ErrorCode::UploadInvalid, $result->error()->errorCode);
        $this->assertSame('Tipo de archivo no permitido', $result->error()->getMessage());
    }

    #[Test]
    public function un_webp_necesita_mas_de_12_bytes(): void
    {
        $twelve = [0x52, 0x49, 0x46, 0x46, 0, 0, 0, 0, 0x57, 0x45, 0x42, 0x50];

        $this->assertTrue(UploadValidator::validate(self::file($twelve))->isErr());
        $this->assertTrue(UploadValidator::validate(self::file([...$twelve, 0x56]))->isOk());
    }

    #[Test]
    public function rechaza_archivos_vacios_o_mayores_a_8_mb(): void
    {
        $empty = UploadValidator::validate(new UploadedFile('x', 'application/pdf', ''));
        $this->assertTrue($empty->isErr());
        $this->assertSame(ErrorCode::UploadInvalid, $empty->error()->errorCode);
        $this->assertSame('Tamaño de archivo no permitido', $empty->error()->getMessage());
        $this->assertSame(['bytes' => 0], $empty->error()->details);

        $tooBig = UploadValidator::validate(self::file(self::PDF, UploadValidator::MAX_UPLOAD_BYTES + 1));
        $this->assertTrue($tooBig->isErr());
        $this->assertSame(['bytes' => UploadValidator::MAX_UPLOAD_BYTES + 1], $tooBig->error()->details);

        $this->assertTrue(UploadValidator::validate(self::file(self::PDF, UploadValidator::MAX_UPLOAD_BYTES))->isOk());
        $this->assertSame(8 * 1024 * 1024, UploadValidator::MAX_UPLOAD_BYTES);
    }

    #[Test]
    public function puede_limitarse_a_imagenes_fotos_de_perfil(): void
    {
        $this->assertTrue(UploadValidator::validate(self::file(self::PDF), ['image'])->isErr());
        $this->assertTrue(UploadValidator::validate(self::file(self::PNG), ['image'])->isOk());
    }

    #[Test]
    public function puede_limitarse_a_pdf(): void
    {
        $this->assertTrue(UploadValidator::validate(self::file(self::PDF), ['pdf'])->isOk());
        $this->assertTrue(UploadValidator::validate(self::file(self::JPEG), ['pdf'])->isErr());
    }
}
