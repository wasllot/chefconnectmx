<?php

declare(strict_types=1);

namespace App\Application\UseCases\Bookings;

use App\Application\Ports\AuditEntry;
use App\Application\Ports\Clock;
use App\Application\Ports\PaymentGateway;
use App\Application\Ports\PaymentRepository;
use App\Application\Ports\RefundRepository;
use App\Application\Ports\RefundStatus;
use App\Application\Ports\Repositories;
use App\Application\Ports\UnitOfWork;
use App\Domain\Booking\BookingStatus;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\Result;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * El administrador ejecuta un reembolso pendiente en la pasarela (RF-11). Es seguro reintentar: la llave de idempotencia es el
 * id del reembolso, así que la pasarela nunca devuelve dos veces.
 */
final readonly class ExecuteRefund
{
    public function __construct(
        private RefundRepository $refunds,
        private PaymentRepository $payments,
        private PaymentGateway $gateway,
        private UnitOfWork $uow,
        private Clock $clock,
        private LoggerInterface $logger,
    ) {}

    /** @return Result<null> */
    public function execute(ExecuteRefundInput $input): Result
    {
        $admin = $input->actor->requireAdmin();
        if ($admin->isErr()) {
            return $admin;
        }

        $refund = $this->refunds->findById($input->refundId);
        if ($refund === null) {
            return Result::fail(ErrorCode::NotFound, 'El reembolso no existe');
        }
        if ($refund->status !== RefundStatus::Pending) {
            return Result::fail(ErrorCode::RefundNotApplicable, 'El reembolso ya fue procesado');
        }
        if ($refund->paymentId === null || ! $refund->amount->isPositive()) {
            return Result::fail(ErrorCode::RefundNotApplicable, 'No hay un pago que reembolsar');
        }

        $payment = $this->payments->findById($refund->paymentId);
        if ($payment === null) {
            return Result::fail(ErrorCode::NotFound, 'El pago original no existe');
        }

        try {
            $providerRefundId = $this->gateway->refund($payment->providerPaymentId, $refund->amount, "refund-{$refund->id}");
        } catch (Throwable $error) {
            $this->logger->error('La pasarela rechazó el reembolso', [
                'refundId' => $refund->id,
                'error' => $error->getMessage(),
            ]);

            return Result::fail(ErrorCode::PaymentGatewayFailure, 'La pasarela no pudo ejecutar el reembolso');
        }

        $now = $this->clock->now();

        /** @var Result<null> */
        return $this->uow->run(static function (Repositories $repositories) use ($refund, $providerRefundId, $input, $now): Result {
            $repositories->refunds->markExecuted($refund->id, $providerRefundId, $input->actor->userId, $now);

            $booking = $repositories->bookings->lockById($refund->bookingId);
            if ($booking === null) {
                return Result::fail(ErrorCode::NotFound, 'La reserva no existe');
            }
            // Una cancelación con reembolso cierra la reserva como "reembolsada". Un reembolso manual (reclamación o pago
            // anómalo) devuelve dinero sin cambiar el estado de la reserva.
            $saved = $booking;
            if ($booking->status() === BookingStatus::Cancelled && $booking->props->cancellation !== null) {
                $refunded = $booking->markRefunded($now);
                if ($refunded->isErr()) {
                    return $refunded;
                }
                $saved = $repositories->bookings->update($refunded->value());
            }

            $repositories->audit->record(new AuditEntry(
                actorId: $input->actor->userId,
                action: 'refund.execute',
                entity: 'booking',
                entityId: $saved->props->folio,
                detail: ['refundId' => $refund->id, 'amountCents' => $refund->amount->cents, 'providerRefundId' => $providerRefundId],
            ));

            return Result::ok(null);
        });
    }
}
