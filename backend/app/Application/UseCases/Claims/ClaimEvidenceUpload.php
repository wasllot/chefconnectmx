<?php

declare(strict_types=1);

namespace App\Application\UseCases\Claims;

use App\Application\Ports\IdGenerator;
use App\Application\Ports\Risk\EvidenceStorage;
use App\Application\Ports\Risk\NewClaimEvidence;
use App\Application\Uploads\UploadedFile;
use App\Application\Uploads\UploadValidator;
use App\Domain\Risk\ClaimParty;
use App\Domain\Rules\RiskRules;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\Result;
use App\Domain\Shared\Text;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Evidencia de una reclamación (M-03): valida los archivos por su firma real (fotos o PDF), aplica el límite de cantidad y de
 * tamaño de `RiskRules`, y los guarda en el disco privado ANTES de la transacción (si la base falla después, se borran).
 */
final readonly class ClaimEvidenceUpload
{
    /** Largo máximo del nombre original que se guarda. */
    private const MAX_FILE_NAME = 160;

    public function __construct(
        private EvidenceStorage $storage,
        private IdGenerator $ids,
        private RiskRules $rules,
        private LoggerInterface $logger,
    ) {}

    /**
     * Valida sin guardar nada. Devuelve los archivos verificados (tipo real y extensión).
     *
     * @param  list<UploadedFile>  $files
     * @return Result<list<array{file: UploadedFile, contentType: string, extension: string}>>
     */
    public function validate(array $files): Result
    {
        if (count($files) > $this->rules->claimEvidenceMaxFiles) {
            return Result::fail(ErrorCode::UploadInvalid, 'Demasiados archivos de evidencia', [
                'maxFiles' => $this->rules->claimEvidenceMaxFiles,
            ]);
        }

        $verified = [];
        foreach ($files as $file) {
            if (strlen($file->data) > $this->rules->claimEvidenceMaxBytes) {
                return Result::fail(ErrorCode::UploadInvalid, 'Un archivo de evidencia es demasiado grande', [
                    'maxBytes' => $this->rules->claimEvidenceMaxBytes,
                ]);
            }
            $check = UploadValidator::validate($file);
            if ($check->isErr()) {
                return $check;
            }
            $verified[] = ['file' => $file, 'contentType' => $check->value()->contentType, 'extension' => $check->value()->extension];
        }

        return Result::ok($verified);
    }

    /**
     * Guarda los archivos ya verificados. Si uno falla, borra los que alcanzó a guardar y responde `upload_failed`.
     *
     * @param  list<array{file: UploadedFile, contentType: string, extension: string}>  $verified
     * @return Result<list<NewClaimEvidence>>
     */
    public function store(array $verified, string $claimId, ClaimParty $party, string $uploadedBy): Result
    {
        $stored = [];
        try {
            foreach ($verified as $item) {
                $id = $this->ids->uuid();
                $path = "{$claimId}/{$party->value}-{$id}.{$item['extension']}";
                $this->storage->put($path, $item['file']->data, $item['contentType']);
                $stored[] = new NewClaimEvidence(
                    id: $id,
                    claimId: $claimId,
                    party: $party,
                    uploadedBy: $uploadedBy,
                    storagePath: $path,
                    fileName: self::fileName($item['file']->fileName, $item['extension']),
                    contentType: $item['contentType'],
                    sizeBytes: strlen($item['file']->data),
                );
            }
        } catch (Throwable $error) {
            $this->logger->error('No se pudo guardar la evidencia de una reclamación', ['error' => $error->getMessage()]);
            $this->discard($stored);

            return Result::fail(ErrorCode::UploadFailed, 'No se pudo guardar la evidencia');
        }

        return Result::ok($stored);
    }

    /**
     * Borra archivos guardados cuya transacción no se confirmó (quedan huérfanos pero privados si el borrado falla).
     *
     * @param  list<NewClaimEvidence>  $stored
     */
    public function discard(array $stored): void
    {
        foreach ($stored as $evidence) {
            try {
                $this->storage->remove($evidence->storagePath);
            } catch (Throwable) {
                // Archivo huérfano, pero privado.
            }
        }
    }

    /** Nombre original sin rutas ni caracteres de control; si queda vacío, uno genérico con la extensión real. */
    private static function fileName(string $original, string $extension): string
    {
        $clean = Text::trim((string) preg_replace('/[\/\\\\\x00-\x1F\x7F]+/u', '_', $original));

        return mb_substr($clean === '' ? "evidencia.{$extension}" : $clean, 0, self::MAX_FILE_NAME);
    }
}
