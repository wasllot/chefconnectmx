<?php

declare(strict_types=1);

namespace App\Application\UseCases\Studio;

use App\Application\Ports\AuditEntry;
use App\Application\Ports\Clock;
use App\Application\Ports\Repositories;
use App\Application\Ports\UnitOfWork;
use App\Domain\Ally\AllyStatus;
use App\Domain\Rules\BusinessRules;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\Result;

/** El aliado publica su perfil cuando cumple todo lo que exige la lista de verificación. */
final readonly class PublishAllyProfile
{
    public function __construct(
        private UnitOfWork $uow,
        private BusinessRules $rules,
        private Clock $clock,
    ) {}

    /** @return Result<null> */
    public function execute(PublishAllyProfileInput $input): Result
    {
        return $this->uow->run(function (Repositories $repositories) use ($input): Result {
            $own = StudioAccess::own($repositories, $input->actor);
            if ($own->isErr()) {
                return $own;
            }
            $view = $own->value();
            if ($view->status !== AllyStatus::Approved) {
                return Result::fail(ErrorCode::Forbidden, 'Tu perfil está oculto por el equipo');
            }

            $readiness = StudioReadinessEvaluator::evaluate($view, $this->rules);
            if (! $readiness->ready) {
                return Result::fail(ErrorCode::PublishBlocked, 'El perfil aún no cumple los requisitos para publicarse', [
                    'issues' => $readiness->issueCodes(),
                    'invalidPackages' => $readiness->invalidPackages,
                ]);
            }

            $repositories->allies->setPublished($view->allyId, $this->clock->now());
            $repositories->audit->record(new AuditEntry(
                actorId: $input->actor->userId,
                action: 'ally.publish',
                entity: 'ally',
                entityId: $view->allyId,
            ));

            return Result::ok(null);
        });
    }
}
