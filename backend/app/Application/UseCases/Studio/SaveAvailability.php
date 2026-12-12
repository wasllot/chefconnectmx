<?php

declare(strict_types=1);

namespace App\Application\UseCases\Studio;

use App\Application\Ports\Repositories;
use App\Application\Ports\UnitOfWork;
use App\Domain\Catalog\AvailabilityPolicy;
use App\Domain\Rules\BusinessRules;
use App\Domain\Shared\Result;

/** Reemplaza el horario semanal y las fechas bloqueadas del aliado (RF-06). */
final readonly class SaveAvailability
{
    public function __construct(
        private UnitOfWork $uow,
        private BusinessRules $rules,
    ) {}

    /** @return Result<StudioChange> */
    public function execute(SaveAvailabilityInput $input): Result
    {
        $valid = AvailabilityPolicy::validate($input->windows, $input->blockedDates);
        if ($valid->isErr()) {
            return $valid;
        }
        $schedule = $valid->value();

        return $this->uow->run(function (Repositories $repositories) use ($input, $schedule): Result {
            $own = StudioAccess::own($repositories, $input->actor);
            if ($own->isErr()) {
                return $own;
            }
            $repositories->studio->setAvailability($own->value()->allyId, $schedule->windows, $schedule->blockedDates);

            return Result::ok(new StudioChange(StudioAccess::unpublishIfIncomplete($repositories, $input->actor, $this->rules)));
        });
    }
}
