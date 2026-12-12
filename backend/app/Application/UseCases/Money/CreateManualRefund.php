<?php

declare(strict_types=1);

namespace App\Application\UseCases\Money;

use App\Application\Ports\AuditEntry;
use App\Application\Ports\IdGenerator;
use App\Application\Ports\NewRefund;
use App\Application\Ports\Repositories;
use App\Application\Ports\UnitOfWork;
use App\Domain\Payment\PaymentStatus;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\Money;
use App\Domain\Shared\Result;
use App\Domain\Shared\Text;

/**
 * Reembolso decidido por el administrador fuera de una cancelación: resolver una reclamación o devolver un pago que quedó marcado
 * como anomalía (monto distinto, reserva vencida, pago duplicado). Solo crea el reembolso pendiente; el dinero sale cuando se
 * ejecuta con `ExecuteRefund`. Nunca se devuelve más de lo pagado.
 */
final readonly class CreateManualRefund
{
    /** Largo máximo del motivo que se guarda en el reembolso. */
    private const MAX_REASON = 300;

    public function __construct(
        private UnitOfWork $uow,
        private IdGenerator $ids,
    ) {}

    /** @return Result<string> el id del reembolso pendiente (`refundId`) */
    public function execute(CreateManualRefundInput $input): Result
    {
        $admin = $input->actor->requireAdmin();
        if ($admin->isErr()) {
            return $admin;
        }
        $reason = Text::trim($input->reason);
        if (! $input->amount->isPositive() || mb_strlen($reason) < 3) {
            return Result::fail(ErrorCode::ValidationFailed, 'Indica un monto positivo y el motivo');
        }

        return $this->uow->run(function (Repositories $r) use ($input, $reason): Result {
            // Se bloquea la reserva para que dos reembolsos simultáneos sobre el mismo pago no sumen de más.
            $r->bookings->lockById($input->bookingId);

            $payment = $r->payments->findById($input->paymentId);
            if ($payment === null || $payment->bookingId !== $input->bookingId) {
                return Result::fail(ErrorCode::NotFound, 'El pago no corresponde a la reserva');
            }
            if ($payment->status !== PaymentStatus::Approved) {
                return Result::fail(ErrorCode::RefundNotApplicable, 'Solo se reembolsan pagos aprobados');
            }

            $alreadyRequested = $r->refunds->totalRequestedFor($payment->id);
            if ($alreadyRequested->add($input->amount)->compare($payment->amount) > 0) {
                return Result::fail(ErrorCode::RefundNotApplicable, 'El reembolso excede lo pagado', [
                    'paidCents' => $payment->amount->cents,
                    'requestedCents' => $alreadyRequested->cents,
                ]);
            }

            $refund = $r->refunds->create(new NewRefund(
                id: $this->ids->uuid(),
                bookingId: $input->bookingId,
                paymentId: $payment->id,
                amount: $input->amount,
                reason: 'manual:'.mb_substr($reason, 0, self::MAX_REASON),
                cancelledBy: null,
                gatewayFeeBorneBy: null,
                allyCharge: Money::zero(),
            ));
            $r->audit->record(new AuditEntry(
                actorId: $input->actor->userId,
                action: 'refund.create',
                entity: 'booking',
                entityId: $input->bookingId,
                detail: ['refundId' => $refund->id, 'amountCents' => $input->amount->cents, 'reason' => $reason],
            ));

            return Result::ok($refund->id);
        });
    }
}
