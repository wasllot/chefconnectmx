<?php

declare(strict_types=1);

namespace App\Application\UseCases\Moderation;

use App\Application\Actor;
use App\Application\Uploads\UploadedFile;
use App\Domain\Ally\AllyType;

/** Solicitud de alta de aliado (`SubmitAllyApplicationInput` del TS): datos del formato de reclutamiento y los cinco documentos. */
final readonly class SubmitAllyApplicationInput
{
    /**
     * @param  list<string>  $languages
     * @param  array<string, UploadedFile>  $files  INE, comprobante de domicilio, CV, fotografía profesional y constancia de situación
     *                                              fiscal, con el valor de `AllyDocumentType` como clave (`'ine'`, `'cv'`…). Puede venir
     *                                              incompleto: el caso de uso responde qué falta.
     */
    public function __construct(
        public Actor $actor,
        public AllyType $type,
        public string $displayName,
        public int $yearsOfExperience,
        public array $languages,
        public ?string $transport,
        public ?string $certifications,
        public string $curp,
        public string $rfc,
        public array $files,
    ) {}
}
