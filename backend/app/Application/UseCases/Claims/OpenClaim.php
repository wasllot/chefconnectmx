<?php

declare(strict_types=1);

namespace App\Application\UseCases\Claims;

use App\Application\Ports\AccountNotifier;
use App\Application\Ports\AuditEntry;
use App\Application\Ports\Clock;
use App\Application\Ports\IdGenerator;
use App\Application\Ports\NewClaim;
use App\Application\Ports\Repositories;
use App\Application\Ports\Risk\NewClaimEvidence;
use App\Application\Ports\UnitOfWork;
use App\Application\ReadModels\BookingQueries;
use App\Application\UseCases\Support\BestEffort;
use App\Domain\Booking\Booking;
use App\Domain\Booking\ClaimPolicy;
use App\Domain\Booking\ClaimResolutionPolicy;
use App\Domain\Risk\ClaimParty;
use App\Domain\Rules\BusinessRules;
use App\Domain\Rules\RiskRules;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\Result;
use App\Domain\Shared\Text;
use DateTimeImmutable;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * El comensal reporta un incumplimiento (dentro de la hora siguiente al servicio) o una afectación a la salud o daños (dentro de
 * 24 horas), con evidencia (RF-12, M-03): fotos o PDF validados por su firma, en un disco privado. Una reclamación abierta retiene
 * el pago al aliado; el aliado tiene `RiskRules::$claimAllyResponseHours` para responder.
 */
final readonly class OpenClaim
{
    /** Largo máximo de la descripción. */
    private const MAX_DESCRIPTION = 2000;

    public function __construct(
        private UnitOfWork $uow,
        private BookingQueries $queries,
        private AccountNotifier $notifier,
        private ClaimEvidenceUpload $evidence,
        private Clock $clock,
        private IdGenerator $ids,
        private LoggerInterface $logger,
        private BusinessRules $rules,
        private RiskRules $riskRules,
    ) {}

    /** @return Result<string> el id de la reclamación (`claimId`) */
    public function execute(OpenClaimInput $input): Result
    {
        $description = Text::trim($input->description);
        if (mb_strlen($description) < 10) {
            return Result::fail(ErrorCode::ValidationFailed, 'Describe lo ocurrido con más detalle');
        }
        $verified = $this->evidence->validate($input->files);
        if ($verified->isErr()) {
            return $verified;
        }

        $now = $this->clock->now();
        // Antes de guardar archivos se comprueba que la reclamación procede (sin candado; se repite dentro de la transacción).
        /** @var Result<null> $allowed */
        $allowed = $this->uow->run(fn (Repositories $r): Result => $this->check($r->bookings->findById($input->bookingId), $input, $now));
        if ($allowed->isErr()) {
            return $allowed;
        }

        $claimId = $this->ids->uuid();
        $stored = $this->evidence->store($verified->value(), $claimId, ClaimParty::Diner, $input->actor->userId);
        if ($stored->isErr()) {
            return $stored;
        }
        $files = $stored->value();
        $paths = [...array_values($input->evidencePaths), ...array_map(static fn (NewClaimEvidence $e): string => $e->storagePath, $files)];

        try {
            $result = $this->persist($input, $description, $now, $claimId, $files, $paths);
        } catch (Throwable $error) {
            // Si la base falla, los archivos ya guardados no deben quedar huérfanos.
            $this->evidence->discard($files);

            throw $error;
        }
        if ($result->isErr()) {
            $this->evidence->discard($files);

            return $result;
        }

        BestEffort::run($this->logger, 'claimOpened', function () use ($input, $description): void {
            $view = $this->queries->getViewById($input->bookingId);
            if ($view !== null) {
                $this->notifier->claimOpened(
                    $view->booking->props->folio,
                    $input->type,
                    $description,
                    ClaimRecipients::diner($view),
                    ClaimRecipients::ally($view),
                );
            }
        });

        return $result;
    }

    /**
     * @param  list<NewClaimEvidence>  $files
     * @param  list<string>  $paths
     * @return Result<string>
     */
    private function persist(OpenClaimInput $input, string $description, DateTimeImmutable $now, string $claimId, array $files, array $paths): Result
    {
        /** @var Result<string> */
        return $this->uow->run(function (Repositories $r) use ($input, $description, $now, $claimId, $files, $paths): Result {
            $booking = $r->bookings->lockById($input->bookingId);
            $allowed = $this->check($booking, $input, $now);
            if ($allowed->isErr() || $booking === null) {
                return $allowed;
            }

            $claim = $r->claims->create(new NewClaim(
                id: $claimId,
                bookingId: $booking->id(),
                openedBy: $input->actor->userId,
                type: $input->type,
                description: mb_substr($description, 0, self::MAX_DESCRIPTION),
                evidencePaths: $paths,
                allyResponseDeadline: ClaimResolutionPolicy::allyResponseDeadline($now, $this->riskRules),
            ));
            foreach ($files as $file) {
                $r->claims->addEvidence($file);
            }
            $r->audit->record(new AuditEntry(
                actorId: $input->actor->userId,
                action: 'claim.open',
                entity: 'booking',
                entityId: $booking->props->folio,
                detail: ['claimId' => $claim->id, 'type' => $input->type->value, 'evidence' => count($files)],
            ));

            return Result::ok($claim->id);
        });
    }

    /** @return Result<null> */
    private function check(?Booking $booking, OpenClaimInput $input, DateTimeImmutable $now): Result
    {
        if ($booking === null) {
            return Result::fail(ErrorCode::NotFound, 'La reserva no existe');
        }
        if ($booking->props->dinerId !== $input->actor->userId) {
            return Result::fail(ErrorCode::Forbidden, 'Solo el comensal puede reclamar');
        }

        return ClaimPolicy::canOpen($booking, $input->type, $now, $this->rules);
    }
}
