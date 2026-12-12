<?php

declare(strict_types=1);

namespace App\Application\UseCases\Panels\Admin;

use App\Application\Ports\AuditEntry;
use App\Application\Ports\Clock;
use App\Application\Ports\Repositories;
use App\Application\Ports\UnitOfWork;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\Result;

/**
 * `PUT /panel/admin/users/{id}/role`: el administrador asigna el rol de una cuenta (`diner`, `ally`, `admin`, `editor`).
 *
 * - Nadie puede cambiar su propio rol (así siempre queda al menos el administrador que actúa).
 * - Si el rol no cambia, no escribe nada.
 * - El cambio y su registro en la bitácora (`user.role_change`, `{ from, to }`) van en la misma transacción, con la fila de la
 *   cuenta bloqueada. `UserRoleStore` comparte la conexión de la unidad de trabajo (no está en `Repositories`, que es de la
 *   fundación), así que participa de la misma transacción.
 */
final readonly class ChangeUserRole
{
    public function __construct(
        private UserRoleStore $roles,
        private UnitOfWork $uow,
        private Clock $clock,
    ) {}

    /** @return Result<RoleChange> */
    public function execute(ChangeUserRoleInput $input): Result
    {
        $allowed = $input->actor->requireAdmin();
        if ($allowed->isErr()) {
            return $allowed;
        }
        if ($input->userId === $input->actor->userId) {
            return Result::fail(ErrorCode::Forbidden, 'No puedes cambiar tu propio rol');
        }

        return $this->uow->run(function (Repositories $repositories) use ($input): Result {
            $previous = $this->roles->lockRole($input->userId);
            if ($previous === null) {
                return Result::fail(ErrorCode::NotFound, 'La cuenta no existe');
            }
            if ($previous === $input->role) {
                return Result::ok(new RoleChange($input->userId, $input->role, $previous));
            }

            $this->roles->updateRole($input->userId, $input->role, $this->clock->now());
            $repositories->audit->record(new AuditEntry(
                actorId: $input->actor->userId,
                action: 'user.role_change',
                entity: 'user',
                entityId: $input->userId,
                detail: ['from' => $previous->value, 'to' => $input->role->value],
            ));

            return Result::ok(new RoleChange($input->userId, $input->role, $previous));
        });
    }
}
