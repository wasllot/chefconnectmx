<?php

declare(strict_types=1);

namespace App\Application\UseCases\Moderation;

use App\Application\Ports\AccountNotifier;
use App\Application\Ports\AuditEntry;
use App\Application\Ports\FileStorage;
use App\Application\Ports\IdGenerator;
use App\Application\Ports\NewAllyApplication;
use App\Application\Ports\NewAllyDocument;
use App\Application\Ports\Repositories;
use App\Application\Ports\StorageBucket;
use App\Application\Ports\StoredFile;
use App\Application\Ports\UnitOfWork;
use App\Application\Ports\UserDirectory;
use App\Application\Uploads\UploadValidator;
use App\Application\UseCases\Support\BestEffort;
use App\Domain\Ally\AllyApplication;
use App\Domain\Ally\AllyApplicationDraft;
use App\Domain\Ally\AllyDocumentType;
use App\Domain\Ally\AllyStatus;
use App\Domain\Ally\MexicanIds;
use App\Domain\Ally\Slug;
use App\Domain\Rules\BusinessRules;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\Result;
use App\Domain\Shared\Text;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Solicitud de alta de aliado (RF-16): datos del formato de reclutamiento y los cinco documentos. Se exigen al menos 2 años de
 * experiencia, CURP/RFC con formato válido y archivos verificados por su contenido real. Los documentos van al almacenamiento
 * privado; solo el administrador los descarga por la API autenticada. Quien fue rechazado puede corregir y volver a enviar.
 */
final readonly class SubmitAllyApplication
{
    /** Idiomas que se guardan como máximo. */
    private const MAX_LANGUAGES = 8;

    /** Largo máximo del nombre original de un documento. */
    private const MAX_FILE_NAME = 120;

    public function __construct(
        private UnitOfWork $uow,
        private FileStorage $storage,
        private AccountNotifier $notifier,
        private UserDirectory $users,
        private IdGenerator $ids,
        private LoggerInterface $logger,
        private BusinessRules $rules,
    ) {}

    /** @return Result<string> el id del perfil de aliado (`allyId`) */
    public function execute(SubmitAllyApplicationInput $input): Result
    {
        $displayName = Text::trim($input->displayName);
        $length = mb_strlen($displayName);
        if ($length < 2 || $length > 80) {
            return Result::fail(ErrorCode::ValidationFailed, 'Indica tu nombre profesional');
        }

        $curp = MexicanIds::parseCurp($input->curp);
        if ($curp->isErr()) {
            return $curp;
        }
        $rfc = MexicanIds::parseRfc($input->rfc);
        if ($rfc->isErr()) {
            return $rfc;
        }

        $provided = array_values(array_filter(
            AllyDocumentType::cases(),
            static fn (AllyDocumentType $type): bool => isset($input->files[$type->value]),
        ));
        $requirements = AllyApplication::validate(new AllyApplicationDraft($input->yearsOfExperience, $provided), $this->rules);
        if ($requirements->isErr()) {
            return $requirements;
        }

        /** @var list<array{type: AllyDocumentType, fileName: string, data: string, contentType: string, extension: string}> $verified */
        $verified = [];
        foreach (AllyDocumentType::cases() as $type) {
            $file = $input->files[$type->value];
            $check = UploadValidator::validate(
                $file,
                $type === AllyDocumentType::ProfessionalPhoto ? [UploadValidator::IMAGE] : [UploadValidator::PDF, UploadValidator::IMAGE],
            );
            if ($check->isErr()) {
                return $check;
            }
            $verified[] = [
                'type' => $type,
                'fileName' => $file->fileName,
                'data' => $file->data,
                'contentType' => $check->value()->contentType,
                'extension' => $check->value()->extension,
            ];
        }

        $existing = $this->uow->run(static fn (Repositories $r) => $r->allies->findByUserId($input->actor->userId));
        if ($existing !== null && $existing->status !== AllyStatus::Rejected) {
            return Result::fail(ErrorCode::AllyApplicationInvalid, 'Ya tienes una solicitud o un perfil de aliado');
        }

        // Los archivos se suben antes de la transacción; si la base de datos falla después, quedan huérfanos pero privados.
        /** @var list<NewAllyDocument> $uploaded */
        $uploaded = [];
        try {
            foreach ($verified as $document) {
                $path = "{$input->actor->userId}/{$document['type']->value}-{$this->ids->uuid()}.{$document['extension']}";
                $this->storage->upload(new StoredFile(StorageBucket::AllyDocuments, $path), $document['data'], $document['contentType']);
                $uploaded[] = new NewAllyDocument($document['type'], $path, mb_substr($document['fileName'], 0, self::MAX_FILE_NAME));
            }
        } catch (Throwable $error) {
            $this->logger->error('No se pudo guardar un documento del aliado', ['error' => $error->getMessage()]);
            foreach ($uploaded as $document) {
                try {
                    $this->storage->remove(new StoredFile(StorageBucket::AllyDocuments, $document->storagePath));
                } catch (Throwable) {
                    // Como `Promise.allSettled`: un archivo que no se pudo borrar queda huérfano, pero privado.
                }
            }

            return Result::fail(ErrorCode::UploadFailed, 'No se pudieron guardar los documentos');
        }

        $languages = array_slice(array_values(array_filter(
            array_map(static fn (string $language): string => Text::trim($language), $input->languages),
            static fn (string $language): bool => $language !== '',
        )), 0, self::MAX_LANGUAGES);

        $allyId = $this->uow->run(function (Repositories $r) use ($input, $existing, $displayName, $languages, $curp, $rfc, $uploaded): string {
            $application = fn (string $allyId, string $slug): NewAllyApplication => new NewAllyApplication(
                allyId: $allyId,
                userId: $input->actor->userId,
                type: $input->type,
                slug: $slug,
                displayName: $displayName,
                experienceYears: $input->yearsOfExperience,
                languages: $languages,
                transport: self::optionalText($input->transport),
                certifications: self::optionalText($input->certifications),
                curp: $curp->value(),
                rfc: $rfc->value(),
                documents: $uploaded,
            );

            if ($existing !== null) {
                $r->allies->resubmitApplication($application($existing->id, $existing->slug));
                $r->audit->record(new AuditEntry($input->actor->userId, 'ally.reapply', 'ally', $existing->id));

                return $existing->id;
            }

            $allyId = $this->ids->uuid();
            $slug = Slug::unique($displayName, static fn (string $candidate): bool => $r->allies->slugExists($candidate));
            $r->allies->createApplication($application($allyId, $slug));
            $r->audit->record(new AuditEntry($input->actor->userId, 'ally.apply', 'ally', $allyId));

            return $allyId;
        });

        BestEffort::run($this->logger, 'allyApplicationReceived', function () use ($input, $displayName): void {
            $user = $this->users->findById($input->actor->userId);
            $this->notifier->allyApplicationReceived($displayName, $user->email ?? '—');
        });

        return Result::ok($allyId);
    }

    /** Texto opcional recortado; vacío = `null` (`value?.trim() || null`). */
    private static function optionalText(?string $value): ?string
    {
        $trimmed = $value === null ? '' : Text::trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
