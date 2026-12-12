<?php

declare(strict_types=1);

namespace App\Application\UseCases\Claims;

use App\Application\Actor;
use App\Application\Uploads\UploadedFile;
use App\Domain\Booking\ClaimType;

/** Reclamación del comensal sobre una reserva (`OpenClaimInput` del TS), con su evidencia (fotos o PDF). */
final readonly class OpenClaimInput
{
    /**
     * @param  list<string>  $evidencePaths  Rutas de evidencia ya subida (contrato anterior; hoy la evidencia llega en `$files`).
     * @param  list<UploadedFile>  $files  Fotos o PDF que adjunta el comensal (sin validar: lo hace el caso de uso).
     */
    public function __construct(
        public string $bookingId,
        public Actor $actor,
        public ClaimType $type,
        public string $description,
        public array $evidencePaths = [],
        public array $files = [],
    ) {}
}
