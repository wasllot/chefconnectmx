<?php

declare(strict_types=1);

namespace App\Application\Ports;

/** Ubicación de un archivo: el cubo y la ruta relativa dentro de él (p. ej. `demo/ana-lopez/foto.jpg`). */
final readonly class StoredFile
{
    public function __construct(
        public StorageBucket $bucket,
        public string $path,
    ) {}
}
