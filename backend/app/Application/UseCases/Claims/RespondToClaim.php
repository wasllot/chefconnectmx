<?php

declare(strict_types=1);

namespace App\Application\UseCases\Claims;

use App\Application\Ports\AuditEntry;
use App\Application\Ports\ClaimRecord;
use App\Application\Ports\ClaimStatus;
use App\Application\Ports\Clock;
use App\Application\Ports\Repositories;
use App\Application\Ports\Risk\RiskNotifier;
use App\Application\Ports\UnitOfWork;
use App\Application\UseCases\Support\BestEffort;
use App\Domain\Booking\ClaimResolutionPolicy;
use App\Domain\Risk\ClaimParty;
use App\Domain\Rules\RiskRules;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\Result;
use App\Domain\Shared\Text;
use DateTimeImmutable;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * El aliado responde una reclamación (M-03): su versión y su evidencia, una sola vez y dentro del plazo. La respuesta no cambia el
 * estado (la reclamación sigue abierta y el pago en pausa): la resuelve el administrador con ambas versiones a la vista.
 */
final readonly class RespondToClaim
{
    private const MIN_RESPONSE = 10;

    private const MAX_RESPONSE = 2000;

    public function __construct(
        private UnitOfWork $uow,
        private ClaimEvidenceUpload $evidence,
        private RiskNotifier $notifier,
        private Clock $clock,
        private LoggerInterface $logger,
        private RiskRules $rules,
    ) {}

    /** @return Result<null> */
    public function execute(RespondToClaimInput $input): Result
    {
        $response = Text::trim($input->response);
        if (mb_strlen($response) < self::MIN_RESPONSE) {
            return Result::fail(ErrorCode::ValidationFailed, 'Explica tu versión con más detalle');
        }
        $verified = $this->evidence->validate($input->files);
        if ($verified->isErr()) {
            return $verified;
        }

        $now = $this->clock->now();
        /** @var Result<array{folio: string, allyName: string}> $allowed */
        $allowed = $this->uow->run(fn (Repositories $r): Result => $this->check($r, $r->claims->findById($input->claimId), $input, $now));
        if ($allowed->isErr()) {
            return $allowed;
        }

        $stored = $this->evidence->store($verified->value(), $input->claimId, ClaimParty::Ally, $input->actor->userId);
        if ($stored->isErr()) {
            return $stored;
        }
        $files = $stored->value();

        try {
            /** @var Result<array{folio: string, allyName: string}> $result */
            $result = $this->uow->run(function (Repositories $r) use ($input, $response, $now, $files): Result {
                $claim = $r->claims->findById($input->claimId);
                if ($claim !== null) {
                    // Orden de candados: reserva → reclamación (como al resolverla).
                    $r->bookings->lockById($claim->bookingId);
                    $claim = $r->claims->lockById($claim->id);
                }
                $allowed = $this->check($r, $claim, $input, $now);
                if ($allowed->isErr() || $claim === null) {
                    return $allowed;
                }

                $r->claims->recordAllyResponse($claim->id, mb_substr($response, 0, self::MAX_RESPONSE), $now);
                foreach ($files as $file) {
                    $r->claims->addEvidence($file);
                }
                $r->audit->record(new AuditEntry(
                    actorId: $input->actor->userId,
                    action: 'claim.respond',
                    entity: 'claim',
                    entityId: $claim->id,
                    detail: ['bookingId' => $claim->bookingId, 'evidence' => count($files)],
                ));

                return $allowed;
            });
        } catch (Throwable $error) {
            // Si la base falla, los archivos ya guardados no deben quedar huérfanos.
            $this->evidence->discard($files);

            throw $error;
        }
        if ($result->isErr()) {
            $this->evidence->discard($files);

            return $result;
        }

        $context = $result->value();
        BestEffort::run($this->logger, 'claimAnswered', fn () => $this->notifier->claimAnswered($context['folio'], $context['allyName']));

        return Result::ok(null);
    }

    /**
     * Solo el aliado de la reserva, con la reclamación abierta, sin respuesta previa y dentro del plazo.
     *
     * @return Result<array{folio: string, allyName: string}>
     */
    private function check(Repositories $r, ?ClaimRecord $claim, RespondToClaimInput $input, DateTimeImmutable $now): Result
    {
        $booking = $claim === null ? null : $r->bookings->findById($claim->bookingId);
        if ($claim === null || $booking === null) {
            return Result::fail(ErrorCode::NotFound, 'La reclamación no existe');
        }
        $ally = $r->allies->findById($booking->props->allyId);
        if ($ally === null || $ally->userId !== $input->actor->userId) {
            return Result::fail(ErrorCode::Forbidden, 'Solo el aliado de la reserva puede responder');
        }

        $deadline = $claim->allyResponseDeadline ?? ClaimResolutionPolicy::allyResponseDeadline($now, $this->rules);
        $open = ClaimResolutionPolicy::canRespond($claim->status === ClaimStatus::Open, $claim->allyRespondedAt, $deadline, $now);
        if ($open->isErr()) {
            return $open;
        }

        return Result::ok(['folio' => $booking->props->folio, 'allyName' => $ally->displayName]);
    }
}
