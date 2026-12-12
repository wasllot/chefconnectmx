<?php

declare(strict_types=1);

namespace App\Application\ReadModels;

use App\Domain\Ally\AllyDocumentType;

/** Un documento de una solicitud de alta (se descarga por `AdminReader::findDocument` + `FileStorage::read`). */
final readonly class AllyApplicationDocumentView
{
    public function __construct(
        public string $id,
        public AllyDocumentType $type,
        public ?string $fileName,
    ) {}
}
