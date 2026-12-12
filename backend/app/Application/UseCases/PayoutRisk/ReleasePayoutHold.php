<?php

declare(strict_types=1);

namespace App\Application\UseCases\PayoutRisk;

use App\Application\Ports\AuditEntry;
use App\Application\Ports\Clock;
use App\Application\Ports\Repositories;
use App\Application\Ports\UnitOfWork;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\Result;
use App\Domain\Shared\Text;

/**
 * El administrador libera una retención de pagos tras revisar al aliado (por ejemplo, confirmó por teléfono que él cambió la
 * CLABE). La nota es obligatoria y queda en la bitácora. Una CLABE en la lista de bloqueo no se libera así: hay que quitarla de la lista.
 */
final readonly class ReleasePayoutHold
{
    public function __construct(
        private UnitOfWork $uow,
        private Clock $clock,
    ) {}

    /** @return Result<null> */
    public function execute(ReleasePayoutHoldInput $input): Result
    {
        $admin = $input->actor->requireAdmin();
        if ($admin->isErr()) {
            return $admin;
        }
        $note = Text::trim($input->note);
        if (mb_strlen($note) < 3) {
            return Result::fail(ErrorCode::ValidationFailed, 'Indica qué revisaste');
        }
        $now = $this->clock->now();

        return $this->uow->run(static function (Repositories $r) use ($input, $note, $now): Result {
            $hold = $r->payoutRisk->lockHold($input->holdId);
            if ($hold === null) {
                return Result::fail(ErrorCode::NotFound, 'La retención no existe');
            }
            if ($hold->releasedAt !== null) {
                return Result::fail(ErrorCode::InvalidTransition, 'La retención ya se liberó');
            }

            $r->payoutRisk->releaseHold($hold->id, $input->actor->userId, mb_substr($note, 0, 1000), $now);
            $r->audit->record(new AuditEntry(
                actorId: $input->actor->userId,
                action: 'payout_hold.release',
                entity: 'ally',
                entityId: $hold->allyId,
                detail: ['holdId' => $hold->id, 'kind' => $hold->kind->value, 'note' => $note],
            ));

            return Result::ok(null);
        });
    }
}
