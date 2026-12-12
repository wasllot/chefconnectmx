<?php

declare(strict_types=1);

namespace App\Application\UseCases\Studio;

use App\Application\Ports\AuditEntry;
use App\Application\Ports\Repositories;
use App\Application\Ports\UnitOfWork;
use App\Domain\Shared\Result;

/** El aliado retira su perfil del catálogo (puede volver a publicarlo si sigue cumpliendo la lista). */
final readonly class UnpublishAllyProfile
{
    public function __construct(private UnitOfWork $uow) {}

    /** @return Result<null> */
    public function execute(UnpublishAllyProfileInput $input): Result
    {
        return $this->uow->run(function (Repositories $repositories) use ($input): Result {
            $own = StudioAccess::own($repositories, $input->actor);
            if ($own->isErr()) {
                return $own;
            }
            $allyId = $own->value()->allyId;

            $repositories->allies->setPublished($allyId, null);
            $repositories->audit->record(new AuditEntry(
                actorId: $input->actor->userId,
                action: 'ally.unpublish',
                entity: 'ally',
                entityId: $allyId,
            ));

            return Result::ok(null);
        });
    }
}
