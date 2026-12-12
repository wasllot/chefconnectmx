<?php

declare(strict_types=1);

namespace App\Application\UseCases\PayoutRisk;

use App\Application\Actor;
use App\Application\Ports\AuditEntry;
use App\Application\Ports\IdGenerator;
use App\Application\Ports\Repositories;
use App\Application\Ports\Risk\NewBlocklistEntry;
use App\Application\Ports\UnitOfWork;
use App\Application\ReadModels\Risk\BlocklistEntryView;
use App\Application\ReadModels\Risk\PayoutRiskReader;
use App\Domain\Ally\MexicanIds;
use App\Domain\Risk\ClabeChangePolicy;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\Result;
use App\Domain\Shared\Text;

/**
 * Lista de bloqueo de CLABEs (M-06), solo el administrador. Una CLABE bloqueada no se puede registrar y, si un aliado ya la tiene
 * como vigente, sus pagos quedan bloqueados hasta que se quite de la lista o el aliado registre otra. Se guarda solo la huella.
 */
final readonly class ManageClabeBlocklist
{
    public function __construct(
        private UnitOfWork $uow,
        private PayoutRiskReader $reader,
        private IdGenerator $ids,
    ) {}

    /** @return Result<list<BlocklistEntryView>> */
    public function list(Actor $actor): Result
    {
        $admin = $actor->requireAdmin();

        return $admin->isErr() ? $admin : Result::ok($this->reader->blocklist());
    }

    /** @return Result<string> el id de la entrada */
    public function add(Actor $actor, string $rawClabe, string $reason): Result
    {
        $admin = $actor->requireAdmin();
        if ($admin->isErr()) {
            return $admin;
        }
        $parsed = MexicanIds::parseClabe($rawClabe);
        if ($parsed->isErr()) {
            return $parsed;
        }
        $reason = Text::trim($reason);
        if (mb_strlen($reason) < 3) {
            return Result::fail(ErrorCode::ValidationFailed, 'Indica el motivo del bloqueo');
        }
        $clabe = $parsed->value();
        $id = $this->ids->uuid();

        return $this->uow->run(static function (Repositories $r) use ($actor, $clabe, $reason, $id): Result {
            $added = $r->payoutRisk->addToBlocklist(new NewBlocklistEntry($id, $clabe, mb_substr($reason, 0, 500), $actor->userId));
            if (! $added) {
                return Result::fail(ErrorCode::ValidationFailed, 'Esa CLABE ya está en la lista de bloqueo');
            }
            $r->audit->record(new AuditEntry(
                actorId: $actor->userId,
                action: 'clabe_blocklist.add',
                entity: 'clabe_blocklist',
                entityId: $id,
                detail: ['bankCode' => ClabeChangePolicy::bankCode($clabe), 'last4' => ClabeChangePolicy::last4($clabe), 'reason' => $reason],
            ));

            return Result::ok($id);
        });
    }

    /** @return Result<null> */
    public function remove(Actor $actor, string $id): Result
    {
        $admin = $actor->requireAdmin();
        if ($admin->isErr()) {
            return $admin;
        }

        return $this->uow->run(static function (Repositories $r) use ($actor, $id): Result {
            if (! $r->payoutRisk->removeFromBlocklist($id)) {
                return Result::fail(ErrorCode::NotFound, 'La entrada no existe');
            }
            $r->audit->record(new AuditEntry($actor->userId, 'clabe_blocklist.remove', 'clabe_blocklist', $id));

            return Result::ok(null);
        });
    }
}
