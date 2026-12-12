<?php

declare(strict_types=1);

namespace App\Application\UseCases\Disputes;

use App\Application\Ports\AuditEntry;
use App\Application\Ports\Clock;
use App\Application\Ports\Repositories;
use App\Application\Ports\UnitOfWork;
use App\Domain\Risk\DisputePolicy;
use App\Domain\Risk\DisputeStatus;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\Result;
use App\Domain\Shared\Text;

/**
 * Avance de un contracargo (M-04): `submitted` (se mandó la evidencia a la pasarela) y la resolución, `won` o `lost` (con nota
 * obligatoria). Al resolverse deja de retener el pago al aliado. Si se pierde, el descuento al aliado no es automático: lo decide el
 * equipo (ver docs/API-F5-DINERO.md).
 */
final readonly class ChangeDisputeStatus
{
    private const MAX_NOTE = 2000;

    public function __construct(
        private UnitOfWork $uow,
        private Clock $clock,
    ) {}

    /** @return Result<null> */
    public function execute(ChangeDisputeStatusInput $input): Result
    {
        $admin = $input->actor->requireAdmin();
        if ($admin->isErr()) {
            return $admin;
        }
        $note = Text::trim($input->note);
        $resolves = $input->status === DisputeStatus::Won || $input->status === DisputeStatus::Lost;
        if ($resolves && mb_strlen($note) < 3) {
            return Result::fail(ErrorCode::ValidationFailed, 'Explica la resolución del contracargo');
        }

        $now = $this->clock->now();

        return $this->uow->run(static function (Repositories $r) use ($input, $note, $now): Result {
            $dispute = $r->disputes->lockById($input->disputeId);
            if ($dispute === null) {
                return Result::fail(ErrorCode::NotFound, 'El contracargo no existe');
            }
            $allowed = DisputePolicy::transition($dispute->status, $input->status);
            if ($allowed->isErr()) {
                return $allowed;
            }

            $r->disputes->changeStatus($dispute->id, $input->status, $note === '' ? null : mb_substr($note, 0, self::MAX_NOTE), $input->actor->userId, $now);
            $r->audit->record(new AuditEntry(
                actorId: $input->actor->userId,
                action: "dispute.{$input->status->value}",
                entity: 'dispute',
                entityId: $dispute->id,
                detail: ['bookingId' => $dispute->bookingId, 'from' => $dispute->status->value, 'note' => $note],
            ));

            return Result::ok(null);
        });
    }
}
