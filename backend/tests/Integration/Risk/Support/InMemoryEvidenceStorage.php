<?php

declare(strict_types=1);

namespace Tests\Integration\Risk\Support;

use App\Application\Ports\Risk\EvidenceStorage;
use RuntimeException;

/** Disco de evidencia en memoria. Con `fail = true` simula el disco caído. */
final class InMemoryEvidenceStorage implements EvidenceStorage
{
    /** @var array<string, array{data: string, contentType: string}> */
    public array $files = [];

    public bool $fail = false;

    public function put(string $path, string $data, string $contentType): void
    {
        if ($this->fail) {
            throw new RuntimeException('disco caído');
        }
        $this->files[$path] = ['data' => $data, 'contentType' => $contentType];
    }

    public function read(string $path): ?string
    {
        return $this->files[$path]['data'] ?? null;
    }

    public function remove(string $path): void
    {
        unset($this->files[$path]);
    }
}
