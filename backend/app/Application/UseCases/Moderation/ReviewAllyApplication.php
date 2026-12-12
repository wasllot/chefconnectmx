<?php

declare(strict_types=1);

namespace App\Application\UseCases\Moderation;

use App\Application\Ports\AccountNotifier;
use App\Application\Ports\AllyAccount;
use App\Application\Ports\AuditEntry;
use App\Application\Ports\Clock;
use App\Application\Ports\Recipient;
use App\Application\Ports\Repositories;
use App\Application\Ports\UnitOfWork;
use App\Application\Ports\UserDirectory;
use App\Application\UseCases\Support\BestEffort;
use App\Application\UserRole;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\Result;
use App\Domain\Shared\Text;
use Psr\Log\LoggerInterface;

/** El administrador aprueba o rechaza una solicitud tras revisar los documentos. Aprobar convierte al usuario en aliado. */
final readonly class ReviewAllyApplication
{
    public function __construct(
        private UnitOfWork $uow,
        private UserDirectory $users,
        private AccountNotifier $notifier,
        private Clock $clock,
        private LoggerInterface $logger,
    ) {}

    /** @return Result<null> */
    public function execute(ReviewAllyApplicationInput $input): Result
    {
        $admin = $input->actor->requireAdmin();
        if ($admin->isErr()) {
            return $admin;
        }
        $note = $input->note === null ? '' : Text::trim($input->note);
        $note = $note === '' ? null : $note;
        if ($input->decision === ApplicationDecision::Reject && mb_strlen($note ?? '') < 3) {
            return Result::fail(ErrorCode::ValidationFailed, 'Explica el motivo del rechazo');
        }

        $now = $this->clock->now();
        /** @var Result<AllyAccount> $result */
        $result = $this->uow->run(static function (Repositories $r) use ($input, $note, $now): Result {
            $ally = $r->allies->findById($input->allyId);
            if ($ally === null) {
                return Result::fail(ErrorCode::NotFound, 'El aliado no existe');
            }
            $next = $ally->status->transitionTo($input->decision->targetStatus());
            if ($next->isErr()) {
                return $next;
            }

            $approve = $input->decision === ApplicationDecision::Approve;
            $r->allies->setStatus($ally->id, $next->value(), $approve ? null : $note, $now);
            if ($approve) {
                $r->allies->setUserRole($ally->userId, UserRole::Ally);
            }
            $r->audit->record(new AuditEntry(
                actorId: $input->actor->userId,
                action: $approve ? 'ally.approve' : 'ally.reject',
                entity: 'ally',
                entityId: $ally->id,
                detail: ['note' => $note],
            ));

            return Result::ok($ally);
        });
        if ($result->isErr()) {
            return $result;
        }

        $ally = $result->value();
        BestEffort::run($this->logger, 'allyApplicationReviewed', function () use ($ally, $input, $note): void {
            $user = $this->users->findById($ally->userId);
            if ($user !== null) {
                $this->notifier->allyApplicationReviewed(
                    new Recipient($user->fullName, $user->email, $user->locale),
                    $input->decision === ApplicationDecision::Approve,
                    $note,
                );
            }
        });

        return Result::ok(null);
    }
}
