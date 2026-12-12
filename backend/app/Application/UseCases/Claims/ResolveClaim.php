<?php

declare(strict_types=1);

namespace App\Application\UseCases\Claims;

use App\Application\Ports\AccountNotifier;
use App\Application\Ports\AuditEntry;
use App\Application\Ports\ClaimStatus;
use App\Application\Ports\Clock;
use App\Application\Ports\IdGenerator;
use App\Application\Ports\NewRefund;
use App\Application\Ports\Repositories;
use App\Application\Ports\UnitOfWork;
use App\Application\ReadModels\BookingQueries;
use App\Application\UseCases\Support\BestEffort;
use App\Domain\Booking\ClaimResolutionPolicy;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\Money;
use App\Domain\Shared\Result;
use App\Domain\Shared\Text;
use Psr\Log\LoggerInterface;

/**
 * El administrador resuelve la reclamación con un resultado tipificado (M-03) y con eso se libera la retención del pago al aliado:
 *
 * - **Reembolso parcial o total**: crea un reembolso PENDIENTE (el dinero sale cuando se ejecuta desde «Dinero», como cualquier
 *   reembolso). Si se decide descontarle al aliado, el cargo viaja en ese reembolso (`allyCharge`) y se descuenta de sus pagos
 *   futuros con el mecanismo de cargos pendientes de `RegisterPayout`.
 * - **Crédito**: queda registrado en la reclamación (se aplica a mano en una reserva futura; no mueve dinero hoy).
 * - **Sin cambio**: solo cierra la reclamación.
 *
 * Nunca se devuelve más de lo que queda por reembolsar del pago, ni se cobra al aliado más que su pago de la reserva.
 */
final readonly class ResolveClaim
{
    public function __construct(
        private UnitOfWork $uow,
        private BookingQueries $queries,
        private AccountNotifier $notifier,
        private Clock $clock,
        private IdGenerator $ids,
        private LoggerInterface $logger,
    ) {}

    /** @return Result<null> */
    public function execute(ResolveClaimInput $input): Result
    {
        $admin = $input->actor->requireAdmin();
        if ($admin->isErr()) {
            return $admin;
        }
        $resolution = Text::trim($input->resolution);
        if (mb_strlen($resolution) < 3) {
            return Result::fail(ErrorCode::ValidationFailed, 'Describe la resolución');
        }

        $now = $this->clock->now();
        /** @var Result<string> $result */
        $result = $this->uow->run(function (Repositories $r) use ($input, $resolution, $now): Result {
            $found = $r->claims->findById($input->claimId);
            if ($found === null) {
                return Result::fail(ErrorCode::NotFound, 'La reclamación no existe');
            }
            // Orden de candados: reserva → reclamación. Dos resoluciones simultáneas no crean dos reembolsos.
            $booking = $r->bookings->lockById($found->bookingId);
            $claim = $r->claims->lockById($found->id);
            if ($claim === null || $booking === null) {
                return Result::fail(ErrorCode::NotFound, 'La reclamación no existe');
            }
            if ($claim->status !== ClaimStatus::Open) {
                return Result::fail(ErrorCode::InvalidTransition, 'La reclamación ya fue resuelta');
            }

            $payment = $r->payments->findApprovedFor($booking->id());
            $refundable = $payment === null
                ? Money::zero()
                : $payment->amount->subtract($r->refunds->totalRequestedFor($payment->id))->max(Money::zero());
            if ($input->outcome->refunds() && $payment === null) {
                return Result::fail(ErrorCode::ClaimResolutionInvalid, 'La reserva no tiene un pago aprobado que reembolsar');
            }

            $settled = ClaimResolutionPolicy::settle(
                $input->outcome,
                $input->amount,
                $input->allyCharge ?? Money::zero(),
                $refundable,
                $booking->props->total,
                $booking->props->allyPayout,
            );
            if ($settled->isErr()) {
                return $settled;
            }
            $settlement = $settled->value();

            $refundId = null;
            if ($payment !== null && $settlement->refund->isPositive()) {
                $refundId = $this->ids->uuid();
                $r->refunds->create(new NewRefund(
                    id: $refundId,
                    bookingId: $booking->id(),
                    paymentId: $payment->id,
                    amount: $settlement->refund,
                    reason: "claim:{$claim->id}",
                    cancelledBy: null,
                    gatewayFeeBorneBy: null,
                    allyCharge: $settlement->allyCharge,
                ));
            }

            $r->claims->resolve($claim->id, $resolution, $input->actor->userId, $now, $settlement, $refundId);
            $r->audit->record(new AuditEntry(
                actorId: $input->actor->userId,
                action: 'claim.resolve',
                entity: 'claim',
                entityId: $claim->id,
                detail: [
                    'bookingId' => $claim->bookingId,
                    'outcome' => $settlement->outcome->value,
                    'refundCents' => $settlement->refund->cents,
                    'creditCents' => $settlement->credit->cents,
                    'allyChargeCents' => $settlement->allyCharge->cents,
                    'refundId' => $refundId,
                ],
            ));

            return Result::ok($claim->bookingId);
        });
        if ($result->isErr()) {
            return $result;
        }

        $bookingId = $result->value();
        BestEffort::run($this->logger, 'claimResolved', function () use ($bookingId, $resolution): void {
            $view = $this->queries->getViewById($bookingId);
            if ($view !== null) {
                $this->notifier->claimResolved(
                    $view->booking->props->folio,
                    $resolution,
                    ClaimRecipients::diner($view),
                    ClaimRecipients::ally($view),
                );
            }
        });

        return Result::ok(null);
    }
}
