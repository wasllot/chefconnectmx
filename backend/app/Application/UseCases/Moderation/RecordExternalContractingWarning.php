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
use App\Domain\Ally\AllyStatus;
use App\Domain\Ally\ExternalContractingConsequence;
use App\Domain\Ally\ExternalContractingPolicy;
use App\Domain\Rules\BusinessRules;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\Result;
use App\Domain\Shared\Text;
use Psr\Log\LoggerInterface;

/**
 * Contratación por fuera de la plataforma: la primera falta es un aviso; la segunda, la baja de la comunidad (RF-17). Queda en la
 * bitácora y el aliado recibe un correo.
 */
final readonly class RecordExternalContractingWarning
{
    public function __construct(
        private UnitOfWork $uow,
        private UserDirectory $users,
        private AccountNotifier $notifier,
        private Clock $clock,
        private LoggerInterface $logger,
        private BusinessRules $rules,
    ) {}

    /** @return Result<RecordedWarning> */
    public function execute(RecordExternalContractingWarningInput $input): Result
    {
        $admin = $input->actor->requireAdmin();
        if ($admin->isErr()) {
            return $admin;
        }
        $reason = Text::trim($input->reason);
        if (mb_strlen($reason) < 3) {
            return Result::fail(ErrorCode::ValidationFailed, 'Describe lo ocurrido');
        }

        $now = $this->clock->now();
        /** @var Result<array{ally: AllyAccount, recorded: RecordedWarning}> $result */
        $result = $this->uow->run(function (Repositories $r) use ($input, $reason, $now): Result {
            $ally = $r->allies->findById($input->allyId);
            if ($ally === null) {
                return Result::fail(ErrorCode::NotFound, 'El aliado no existe');
            }
            $previous = $r->allies->countWarnings($ally->id);
            $consequence = ExternalContractingPolicy::consequence($previous, $this->rules);

            $warnings = $r->allies->addWarning($ally->id, $reason, $input->actor->userId);
            $removed = false;
            if ($consequence === ExternalContractingConsequence::Remove && $ally->status->canTransitionTo(AllyStatus::Removed)) {
                $r->allies->setStatus($ally->id, AllyStatus::Removed, $reason, $now);
                $removed = true;
            }
            $r->audit->record(new AuditEntry(
                actorId: $input->actor->userId,
                action: $removed ? 'ally.remove' : 'ally.warn',
                entity: 'ally',
                entityId: $ally->id,
                detail: ['reason' => $reason, 'previousWarnings' => $previous],
            ));

            return Result::ok(['ally' => $ally, 'recorded' => new RecordedWarning($warnings, $removed)]);
        });
        if ($result->isErr()) {
            return $result;
        }

        ['ally' => $ally, 'recorded' => $recorded] = $result->value();
        BestEffort::run($this->logger, 'allyWarned', function () use ($ally, $recorded, $reason): void {
            $user = $this->users->findById($ally->userId);
            if ($user !== null) {
                $this->notifier->allyWarned(new Recipient($user->fullName, $user->email, $user->locale), $recorded->removed, $reason);
            }
        });

        return Result::ok($recorded);
    }
}
