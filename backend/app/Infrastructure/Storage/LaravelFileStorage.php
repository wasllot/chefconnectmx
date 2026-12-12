<?php

declare(strict_types=1);

namespace App\Infrastructure\Storage;

use App\Application\Ports\FileStorage;
use App\Application\Ports\StorageBucket;
use App\Application\Ports\StoredFile;
use App\Domain\Shared\InvariantError;
use Illuminate\Container\Attributes\Config;
use Illuminate\Contracts\Filesystem\Cloud;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use Illuminate\Contracts\Filesystem\Filesystem;
use RuntimeException;

/**
 * Archivos en los discos de Laravel (equivale a `local-file-storage.ts` / `supabase-file-storage.ts`):
 *  - `ally-media` (público): fotos del perfil, platillos y paquetes; `urlFor` da su URL pública (`{APP_URL}/storage/ally-media/…`).
 *  - `ally-documents` (privado): INE, comprobante de domicilio, CV…; no tiene URL, el administrador los descarga con `read()`.
 *
 * Las rutas las genera la aplicación, pero se validan igual: nada de `..`, rutas absolutas ni bytes nulos.
 */
final class LaravelFileStorage implements FileStorage
{
    public function __construct(
        private readonly FilesystemFactory $filesystems,
        #[Config('chefconnect.storage.public_disk')]
        private readonly string $publicDisk = 'ally-media',
        #[Config('chefconnect.storage.private_disk')]
        private readonly string $privateDisk = 'ally-documents',
    ) {}

    public function upload(StoredFile $file, string $data, string $contentType): void
    {
        $path = self::safePath($file);
        $stored = $this->disk($file->bucket)->put($path, $data, [
            'visibility' => $file->bucket->isPublic() ? Filesystem::VISIBILITY_PUBLIC : Filesystem::VISIBILITY_PRIVATE,
            // Lo usan los discos en la nube (S3); el disco local lo ignora.
            'ContentType' => $contentType,
        ]);
        if ($stored === false) {
            throw new RuntimeException("No se pudo guardar {$file->bucket->value}/{$path}");
        }
    }

    public function urlFor(StoredFile $file): string
    {
        if (! $file->bucket->isPublic()) {
            throw new InvariantError('Los documentos privados no tienen URL pública', ['bucket' => $file->bucket->value]);
        }

        return $this->disk($file->bucket)->url(self::safePath($file));
    }

    public function read(StoredFile $file): ?string
    {
        $path = self::safePath($file);
        $disk = $this->disk($file->bucket);
        if (! $disk->exists($path)) {
            return null;
        }

        return $disk->get($path);
    }

    public function remove(StoredFile $file): void
    {
        $path = self::safePath($file);
        $disk = $this->disk($file->bucket);
        if ($disk->exists($path)) {
            $disk->delete($path);
        }
    }

    private function disk(StorageBucket $bucket): Cloud
    {
        $name = $bucket->isPublic() ? $this->publicDisk : $this->privateDisk;
        $disk = $this->filesystems->disk($name);
        if (! $disk instanceof Cloud) {
            throw new RuntimeException("El disco {$name} no admite URL (revisa config/filesystems.php)");
        }

        return $disk;
    }

    /** Ruta relativa segura dentro del disco: rechaza `..`, rutas absolutas y bytes nulos (`resolve` del TS). */
    private static function safePath(StoredFile $file): string
    {
        $path = str_replace('\\', '/', $file->path);
        $segments = explode('/', $path);
        if (
            trim($path) === ''
            || str_contains($path, "\0")
            || str_starts_with($path, '/')
            || preg_match('/^[A-Za-z]:/', $path) === 1
            || in_array('..', $segments, true)
        ) {
            throw new InvariantError('Ruta de archivo no permitida', ['bucket' => $file->bucket->value]);
        }

        return $path;
    }
}
