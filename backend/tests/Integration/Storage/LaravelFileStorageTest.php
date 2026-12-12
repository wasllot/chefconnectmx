<?php

declare(strict_types=1);

namespace Tests\Integration\Storage;

use App\Application\Ports\FileStorage;
use App\Application\Ports\StorageBucket;
use App\Application\Ports\StoredFile;
use App\Domain\Shared\InvariantError;
use App\Infrastructure\Storage\LaravelFileStorage;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Archivos en los discos de Laravel: `ally-media` público (con URL) y `ally-documents` privado (sin URL, solo lectura). */
final class LaravelFileStorageTest extends TestCase
{
    private FileStorage $storage;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('ally-media', ['url' => 'https://api.test/storage/ally-media']);
        Storage::fake('ally-documents');
        $this->storage = $this->app->make(FileStorage::class);
    }

    private static function media(string $path): StoredFile
    {
        return new StoredFile(StorageBucket::AllyMedia, $path);
    }

    private static function document(string $path): StoredFile
    {
        return new StoredFile(StorageBucket::AllyDocuments, $path);
    }

    public function test_el_contenedor_usa_los_discos_de_laravel(): void
    {
        $this->assertInstanceOf(LaravelFileStorage::class, $this->storage);
    }

    public function test_una_foto_publica_se_guarda_en_ally_media_y_tiene_url_publica(): void
    {
        $this->storage->upload(self::media('demo/mariana-ortega/avatar.jpg'), "\xFF\xD8\xFF foto", 'image/jpeg');

        Storage::disk('ally-media')->assertExists('demo/mariana-ortega/avatar.jpg');
        Storage::disk('ally-documents')->assertMissing('demo/mariana-ortega/avatar.jpg');
        $this->assertSame("\xFF\xD8\xFF foto", $this->storage->read(self::media('demo/mariana-ortega/avatar.jpg')));
        $this->assertSame(
            'https://api.test/storage/ally-media/demo/mariana-ortega/avatar.jpg',
            $this->storage->urlFor(self::media('demo/mariana-ortega/avatar.jpg')),
        );
    }

    public function test_un_documento_privado_se_lee_pero_no_tiene_url(): void
    {
        $this->storage->upload(self::document('allies/123/ine.pdf'), '%PDF-1.7 ine', 'application/pdf');

        Storage::disk('ally-documents')->assertExists('allies/123/ine.pdf');
        Storage::disk('ally-media')->assertMissing('allies/123/ine.pdf');
        $this->assertSame('%PDF-1.7 ine', $this->storage->read(self::document('allies/123/ine.pdf')));

        $this->expectException(InvariantError::class);
        $this->storage->urlFor(self::document('allies/123/ine.pdf'));
    }

    public function test_subir_a_la_misma_ruta_reemplaza_el_archivo(): void
    {
        $this->storage->upload(self::media('a/foto.png'), 'vieja', 'image/png');
        $this->storage->upload(self::media('a/foto.png'), 'nueva', 'image/png');

        $this->assertSame('nueva', $this->storage->read(self::media('a/foto.png')));
    }

    public function test_leer_un_archivo_que_no_existe_devuelve_null(): void
    {
        $this->assertNull($this->storage->read(self::document('no/existe.pdf')));
        $this->assertNull($this->storage->read(self::media('no/existe.jpg')));
    }

    public function test_borrar_quita_el_archivo_y_no_falla_si_no_existe(): void
    {
        $this->storage->upload(self::media('a/foto.webp'), 'x', 'image/webp');

        $this->storage->remove(self::media('a/foto.webp'));
        $this->storage->remove(self::media('a/foto.webp'));
        $this->storage->remove(self::document('nunca/existio.pdf'));

        Storage::disk('ally-media')->assertMissing('a/foto.webp');
    }

    /** @return array<string, array{string}> */
    public static function unsafePaths(): array
    {
        return [
            'sube de carpeta' => ['../secretos.txt'],
            'sube en medio' => ['a/../../b.txt'],
            'absoluta' => ['/etc/passwd'],
            'unidad de Windows' => ['C:\\Windows\\win.ini'],
            'diagonal invertida' => ['a\\..\\..\\b.txt'],
            'byte nulo' => ["a\0.jpg"],
            'vacía' => [''],
        ];
    }

    #[DataProvider('unsafePaths')]
    public function test_rechaza_rutas_que_salen_del_disco(string $path): void
    {
        $this->expectException(InvariantError::class);
        $this->storage->upload(self::document($path), 'x', 'text/plain');
    }

    public function test_las_rutas_inseguras_tambien_se_rechazan_al_leer_y_borrar(): void
    {
        foreach ([fn () => $this->storage->read(self::document('../x')), fn () => $this->storage->remove(self::media('../x'))] as $operation) {
            try {
                $operation();
                $this->fail('Debió rechazar la ruta');
            } catch (InvariantError $error) {
                $this->assertSame('Ruta de archivo no permitida', $error->getMessage());
            }
        }
    }
}
