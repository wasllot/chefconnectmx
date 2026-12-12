<?php

declare(strict_types=1);

namespace App\Application\ReadModels;

/** Ubicación de un documento privado de un aliado: la ruta dentro del bucket `ally-documents`. */
final readonly class StoredDocument
{
    public function __construct(
        public string $id,
        public string $allyId,
        public string $path,
        public ?string $fileName,
    ) {}
}
