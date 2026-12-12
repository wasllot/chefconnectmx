<?php

declare(strict_types=1);

namespace App\Application\Ports;

use App\Domain\Ally\AllyDocumentType;

/** Documento entregado con una solicitud de alta (ya subido al bucket privado `ally-documents`). */
final readonly class NewAllyDocument
{
    public function __construct(
        public AllyDocumentType $type,
        public string $storagePath,
        public string $fileName,
    ) {}
}
