<?php

declare(strict_types=1);

namespace App\Application\UseCases\Moderation;

use App\Application\Ports\AllyAccount;
use App\Application\Ports\AuditEntry;
use App\Application\Ports\Clock;
use App\Application\Ports\Repositories;
use App\Application\Ports\UnitOfWork;
use App\Domain\Ally\AllyStatus;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\Result;

/** El administrador oculta un perfil que incumple los T&C (o lo vuelve a mostrar, sin perder su publicación). */
final readonly class SetAllyVisibility
{
    public function __construct(
        private UnitOfWork $uow,
        private Clock $clock,
    ) {}

    /** @return Result<AllyAccount> la cuenta del aliado con su nuevo estatus */
    public function execute(SetAllyVisibilityInput $input): Result
    {
        $admin = $input->actor->requireAdmin();
        if ($admin->isErr()) {
            return $admin;
        }
        $now = $this->clock->now();

        return $this->uow->run(static function (Repositories $r) use ($input, $now): Result {
            $ally = $r->allies->findById($input->allyId);
            if ($ally === null) {
                return Result::fail(ErrorCode::NotFound, 'El aliado no existe');
            }
            $next = $ally->status->transitionTo($input->visible ? AllyStatus::Approved : AllyStatus::Hidden);
            if ($next->isErr()) {
                return $next;
            }

            $r->allies->setStatus($ally->id, $next->value(), null, $now);
            $r->audit->record(new AuditEntry(
                actorId: $input->actor->userId,
                action: $input->visible ? 'ally.unhide' : 'ally.hide',
                entity: 'ally',
                entityId: $ally->id,
            ));

            return Result::ok(new AllyAccount(
                id: $ally->id,
                userId: $ally->userId,
                displayName: $ally->displayName,
                slug: $ally->slug,
                type: $ally->type,
                status: $next->value(),
                publishedAt: $ally->publishedAt,
            ));
        });
    }
}
