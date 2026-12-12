<?php

declare(strict_types=1);

namespace App\Application\UseCases\Reviews;

use App\Application\Ports\AuditEntry;
use App\Application\Ports\Repositories;
use App\Application\Ports\UnitOfWork;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\Result;

/** El administrador oculta (o vuelve a mostrar) una reseña que incumple los T&C. Queda en la bitácora. */
final readonly class ModerateReview
{
    public function __construct(private UnitOfWork $uow) {}

    /** @return Result<null> */
    public function execute(ModerateReviewInput $input): Result
    {
        $admin = $input->actor->requireAdmin();
        if ($admin->isErr()) {
            return $admin;
        }

        return $this->uow->run(static function (Repositories $r) use ($input): Result {
            if (! $r->reviews->setVisible($input->reviewId, $input->visible)) {
                return Result::fail(ErrorCode::NotFound, 'La reseña no existe');
            }
            $r->audit->record(new AuditEntry(
                actorId: $input->actor->userId,
                action: $input->visible ? 'review.show' : 'review.hide',
                entity: 'review',
                entityId: $input->reviewId,
            ));

            return Result::ok(null);
        });
    }
}
