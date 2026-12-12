<?php

declare(strict_types=1);

namespace App\Application\UseCases\Studio;

use App\Application\Ports\Repositories;
use App\Application\Ports\UnitOfWork;
use App\Domain\Rules\BusinessRules;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\Result;

/** Archiva un platillo propio y lo quita de los tiempos de los paquetes (las reservas hechas conservan su selección). */
final readonly class ArchiveDish
{
    public function __construct(
        private UnitOfWork $uow,
        private BusinessRules $rules,
    ) {}

    /** @return Result<StudioChange> */
    public function execute(ArchiveDishInput $input): Result
    {
        return $this->uow->run(function (Repositories $repositories) use ($input): Result {
            $own = StudioAccess::own($repositories, $input->actor);
            if ($own->isErr()) {
                return $own;
            }
            if (! $repositories->studio->archiveDish($own->value()->allyId, $input->dishId)) {
                return Result::fail(ErrorCode::NotFound, 'El platillo no existe');
            }

            return Result::ok(new StudioChange(StudioAccess::unpublishIfIncomplete($repositories, $input->actor, $this->rules)));
        });
    }
}
