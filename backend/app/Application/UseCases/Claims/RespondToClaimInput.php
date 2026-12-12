<?php

declare(strict_types=1);

namespace App\Application\UseCases\Claims;

use App\Application\Actor;
use App\Application\Uploads\UploadedFile;

/** Respuesta del aliado a una reclamación: su versión y, si quiere, evidencia (fotos o PDF). */
final readonly class RespondToClaimInput
{
    /**
     * @param  list<UploadedFile>  $files
     */
    public function __construct(
        public string $claimId,
        public Actor $actor,
        public string $response,
        public array $files = [],
    ) {}
}
