<?php

declare(strict_types=1);

namespace App\Application\UseCases\Studio;

use App\Application\Ports\Repositories;
use App\Application\Ports\UnitOfWork;
use App\Domain\Rules\BusinessRules;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\Result;

/** Archiva un paquete propio (las reservas hechas siguen apuntando a él); si el perfil queda incompleto, se despublica. */
final readonly class ArchivePackage
{
    public function __construct(
        private UnitOfWork $uow,
        private BusinessRules $rules,
    ) {}

    /** @return Result<StudioChange> */
    public function execute(ArchivePackageInput $input): Result
    {
        return $this->uow->run(function (Repositories $repositories) use ($input): Result {
            $own = StudioAccess::own($repositories, $input->actor);
            if ($own->isErr()) {
                return $own;
            }
            if (! $repositories->studio->archivePackage($own->value()->allyId, $input->packageId)) {
                return Result::fail(ErrorCode::NotFound, 'El paquete no existe');
            }

            return Result::ok(new StudioChange(StudioAccess::unpublishIfIncomplete($repositories, $input->actor, $this->rules)));
        });
    }
}
