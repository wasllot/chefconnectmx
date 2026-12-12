<?php

declare(strict_types=1);

namespace App\Infrastructure\Storage;

use App\Application\Ports\Risk\EvidenceStorage;
use App\Domain\Shared\InvariantError;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use Illuminate\Contracts\Filesystem\Filesystem;
use RuntimeException;

/**
 * Evidencia de reclamaciones en el disco PRIVADO `claim-evidence` (`storage/app/private/claim-evidence`, fuera de `public/`). No
 * tiene URL: solo sale por `GET /claims/evidence/{id}` a las personas de la reclamación y al administrador.
 *
 * Las rutas las genera la aplicación, pero se validan igual: nada de `..`, rutas absolutas ni bytes nulos.
 */
final readonly class LaravelEvidenceStorage implements EvidenceStorage
{
    public const DISK = 'claim-evidence';

    public function __construct(private FilesystemFactory $filesystems) {}

    public function put(string $path, string $data, string $contentType): void
    {
        $stored = $this->disk()->put(self::safe($path), $data, ['visibility' => Filesystem::VISIBILITY_PRIVATE, 'ContentType' => $contentType]);
        if ($stored === false) {
            throw new RuntimeException('No se pudo guardar la evidencia');
        }
    }

    public function read(string $path): ?string
    {
        $safe = self::safe($path);
        $disk = $this->disk();

        return $disk->exists($safe) ? $disk->get($safe) : null;
    }

    public function remove(string $path): void
    {
        $safe = self::safe($path);
        $disk = $this->disk();
        if ($disk->exists($safe)) {
            $disk->delete($safe);
        }
    }

    private function disk(): Filesystem
    {
        return $this->filesystems->disk(self::DISK);
    }

    private static function safe(string $path): string
    {
        $normalized = str_replace('\\', '/', $path);
        if (
            trim($normalized) === ''
            || str_contains($normalized, "\0")
            || str_starts_with($normalized, '/')
            || preg_match('/^[A-Za-z]:/', $normalized) === 1
            || in_array('..', explode('/', $normalized), true)
        ) {
            throw new InvariantError('Ruta de evidencia no permitida');
        }

        return $normalized;
    }
}
