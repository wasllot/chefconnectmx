<?php

declare(strict_types=1);

namespace App\Application\UseCases\Claims;

/** Archivo de evidencia listo para entregar. */
final readonly class ClaimEvidenceDownload
{
    public function __construct(
        public string $fileName,
        public string $contentType,
        public string $data,
    ) {}
}
