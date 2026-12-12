<?php

declare(strict_types=1);

namespace App\Application\UseCases\Claims;

use App\Application\Actor;
use App\Application\Ports\Risk\EvidenceStorage;
use App\Application\ReadModels\Risk\ClaimReader;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\Result;
use Psr\Log\LoggerInterface;

/**
 * Descarga de un archivo de evidencia: solo el comensal de la reclamación, el aliado de la reserva y el administrador (a cualquier
 * otra persona, `not_found`). Cada apertura queda en el registro.
 */
final readonly class GetClaimEvidence
{
    public function __construct(
        private ClaimReader $claims,
        private EvidenceStorage $storage,
        private LoggerInterface $logger,
    ) {}

    /** @return Result<ClaimEvidenceDownload> */
    public function execute(Actor $actor, string $evidenceId): Result
    {
        $file = $this->claims->findEvidence($evidenceId);
        if ($file === null || ! ClaimAccess::canSee($actor, $file->dinerId, $file->allyUserId)) {
            return Result::fail(ErrorCode::NotFound, 'El archivo no existe');
        }
        $data = $this->storage->read($file->path);
        if ($data === null) {
            return Result::fail(ErrorCode::NotFound, 'El archivo no existe');
        }

        $this->logger->info('Evidencia de reclamación abierta', [
            'evidenceId' => $file->id,
            'claimId' => $file->claimId,
            'userId' => $actor->userId,
        ]);

        return Result::ok(new ClaimEvidenceDownload($file->fileName, $file->contentType, $data));
    }
}
