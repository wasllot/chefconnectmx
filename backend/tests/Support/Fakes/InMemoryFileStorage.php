<?php

declare(strict_types=1);

namespace Tests\Support\Fakes;

use App\Application\Ports\FileStorage;
use App\Application\Ports\StorageBucket;
use App\Application\Ports\StoredFile;
use App\Domain\Shared\InvariantError;
use RuntimeException;

/** Almacenamiento en memoria: guarda los archivos para poder afirmar sobre ellos. Con `failUploads = true` simula el disco caído. */
final class InMemoryFileStorage implements FileStorage
{
    /** @var array<string, array{data: string, contentType: string}> llave "bucket/ruta" */
    public array $files = [];

    public bool $failUploads = false;

    public function upload(StoredFile $file, string $data, string $contentType): void
    {
        if ($this->failUploads) {
            throw new RuntimeException('almacenamiento caído');
        }
        $this->files[self::key($file)] = ['data' => $data, 'contentType' => $contentType];
    }

    public function urlFor(StoredFile $file): string
    {
        if ($file->bucket === StorageBucket::AllyDocuments) {
            throw new InvariantError('Los documentos privados no tienen URL pública');
        }

        return 'https://files.test/'.self::key($file);
    }

    public function read(StoredFile $file): ?string
    {
        return $this->files[self::key($file)]['data'] ?? null;
    }

    public function remove(StoredFile $file): void
    {
        unset($this->files[self::key($file)]);
    }

    public function has(StorageBucket $bucket, string $path): bool
    {
        return isset($this->files[$bucket->value.'/'.$path]);
    }

    private static function key(StoredFile $file): string
    {
        return $file->bucket->value.'/'.$file->path;
    }
}
