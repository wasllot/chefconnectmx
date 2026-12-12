<?php

declare(strict_types=1);

namespace App\Application\UseCases\Studio;

use App\Application\Ports\AuditEntry;
use App\Application\Ports\Clock;
use App\Application\Ports\IdGenerator;
use App\Application\Ports\Recipient;
use App\Application\Ports\Repositories;
use App\Application\Ports\Risk\NewClabeChange;
use App\Application\Ports\Risk\NewPayoutHold;
use App\Application\Ports\Risk\RiskNotifier;
use App\Application\Ports\UnitOfWork;
use App\Application\Ports\UserDirectory;
use App\Application\UseCases\Support\BestEffort;
use App\Domain\Ally\MexicanIds;
use App\Domain\Risk\ClabeChangeDecision;
use App\Domain\Risk\ClabeChangePolicy;
use App\Domain\Risk\PayoutHoldKind;
use App\Domain\Rules\RiskRules;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\Result;
use Psr\Log\LoggerInterface;

/**
 * La CLABE donde se le transfiere su pago; se valida con el dígito verificador para evitar errores de captura.
 *
 * Antifraude (M-06): una CLABE de la lista de bloqueo se rechaza (`clabe_blocked`, y el intento queda en la bitácora). CAMBIAR la
 * CLABE retiene el siguiente pago `RiskRules::$clabeChangeHoldHours` horas y se le avisa al aliado por correo; si además rebasa los
 * cambios permitidos en la ventana, los pagos quedan bloqueados hasta que el administrador lo revise. La primera CLABE (alta) o
 * volver a capturar la misma no retienen nada.
 */
final readonly class SetPayoutAccount
{
    public function __construct(
        private UnitOfWork $uow,
        private Clock $clock,
        private IdGenerator $ids,
        private RiskNotifier $notifier,
        private UserDirectory $users,
        private LoggerInterface $logger,
        private RiskRules $rules,
    ) {}

    /** @return Result<null> */
    public function execute(SetPayoutAccountInput $input): Result
    {
        $parsed = MexicanIds::parseClabe($input->clabe);
        if ($parsed->isErr()) {
            return $parsed;
        }
        $clabe = $parsed->value();
        $now = $this->clock->now();

        /** @var Result<?ClabeChangeDecision> $result */
        $result = $this->uow->run(function (Repositories $repositories) use ($input, $clabe, $now): Result {
            $own = StudioAccess::own($repositories, $input->actor);
            if ($own->isErr()) {
                return $own;
            }
            $allyId = $own->value()->allyId;
            $last4 = ClabeChangePolicy::last4($clabe);

            if ($repositories->payoutRisk->isBlocklisted($clabe)) {
                // El intento se registra aunque se rechace (la transacción se confirma sin otros cambios).
                $repositories->audit->record(new AuditEntry(
                    actorId: $input->actor->userId,
                    action: 'ally.payout_account_blocked',
                    entity: 'ally',
                    entityId: $allyId,
                    detail: ['last4' => $last4],
                ));

                return Result::fail(ErrorCode::ClabeBlocked, 'Esta CLABE no se puede registrar');
            }

            $previous = $repositories->payoutRisk->currentClabe($allyId);
            if ($previous === $clabe) {
                return Result::ok(null);
            }
            $isChange = $previous !== null;
            $decision = ClabeChangePolicy::decide(
                $isChange,
                $repositories->payoutRisk->countChangesSince($allyId, ClabeChangePolicy::windowStart($now, $this->rules)),
                $now,
                $this->rules,
            );

            $repositories->studio->setPayoutAccount($allyId, $clabe);
            $repositories->payoutRisk->recordClabeChange(new NewClabeChange(
                id: $this->ids->uuid(),
                allyId: $allyId,
                clabe: $clabe,
                previousLast4: $previous === null ? null : ClabeChangePolicy::last4($previous),
                isChange: $isChange,
                changedBy: $input->actor->userId,
            ));
            if ($decision->holdUntil !== null) {
                $repositories->payoutRisk->createHold(new NewPayoutHold(
                    id: $this->ids->uuid(),
                    allyId: $allyId,
                    kind: PayoutHoldKind::ClabeChange,
                    heldUntil: $decision->holdUntil,
                    detail: ['last4' => $last4, 'previousLast4' => $previous === null ? null : ClabeChangePolicy::last4($previous)],
                ));
            }
            if ($decision->blockForReview) {
                $repositories->payoutRisk->createHold(new NewPayoutHold(
                    id: $this->ids->uuid(),
                    allyId: $allyId,
                    kind: PayoutHoldKind::Velocity,
                    heldUntil: null,
                    detail: ['changesInWindow' => $decision->changesInWindow, 'windowDays' => $this->rules->clabeVelocityWindowDays],
                ));
            }
            $repositories->audit->record(new AuditEntry(
                actorId: $input->actor->userId,
                action: 'ally.payout_account',
                entity: 'ally',
                entityId: $allyId,
                detail: [
                    'last4' => $last4,
                    'isChange' => $isChange,
                    'heldUntil' => $decision->holdUntil?->format('Y-m-d\TH:i:s.v\Z'),
                    'blocked' => $decision->blockForReview,
                ],
            ));

            return Result::ok($isChange ? $decision : null);
        });
        if ($result->isErr()) {
            return $result;
        }

        $decision = $result->value();
        if ($decision !== null) {
            BestEffort::run($this->logger, 'clabeChanged', function () use ($input, $clabe, $decision): void {
                $user = $this->users->findById($input->actor->userId);
                if ($user !== null) {
                    $this->notifier->clabeChanged(
                        new Recipient($user->fullName, $user->email, $user->locale),
                        ClabeChangePolicy::last4($clabe),
                        $decision->holdUntil,
                        $decision->blockForReview,
                    );
                }
            });
        }

        return Result::ok(null);
    }
}
