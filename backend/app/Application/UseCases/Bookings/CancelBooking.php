<?php

declare(strict_types=1);

namespace App\Application\UseCases\Bookings;

use App\Application\Ports\AuditEntry;
use App\Application\Ports\BookingNotifier;
use App\Application\Ports\Clock;
use App\Application\Ports\IdGenerator;
use App\Application\Ports\NewRefund;
use App\Application\Ports\Repositories;
use App\Application\Ports\UnitOfWork;
use App\Application\ReadModels\BookingQueries;
use App\Application\UseCases\Support\BestEffort;
use App\Domain\Booking\Booking;
use App\Domain\Booking\CancelBookingInput as BookingCancellation;
use App\Domain\Booking\CancellationReason;
use App\Domain\Booking\CancelledBy;
use App\Domain\Booking\OutcomeKind;
use App\Domain\Booking\RefundOutcome;
use App\Domain\Rules\BusinessRules;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\Money;
use App\Domain\Shared\Result;
use Psr\Log\LoggerInterface;

/**
 * Cancelación (RF-11): el comensal, el aliado o el administrador. La política calcula automáticamente el reembolso, lo que
 * recibe el aliado y quién absorbe la comisión de la pasarela. El administrador ejecuta después el reembolso (ver
 * `ExecuteRefund`). Por fuerza mayor (solo el administrador) la reserva no se cancela: se concede reprogramar sin costo.
 */
final readonly class CancelBooking
{
    public function __construct(
        private BookingQueries $queries,
        private UnitOfWork $uow,
        private BookingNotifier $notifier,
        private Clock $clock,
        private IdGenerator $ids,
        private LoggerInterface $logger,
        private BusinessRules $rules,
    ) {}

    /** @return Result<CancelBookingOutput> */
    public function execute(CancelBookingInput $input): Result
    {
        $view = $this->queries->getViewById($input->bookingId);
        if ($view === null) {
            return Result::fail(ErrorCode::NotFound, 'La reserva no existe');
        }

        $party = $this->resolveParty($input, $view->booking, $view->ally->userId);
        if ($party->isErr()) {
            return $party;
        }
        if ($input->reason === CancellationReason::ForceMajeure && ! $input->actor->isAdmin()) {
            return Result::fail(ErrorCode::Forbidden, 'Solo el administrador puede declarar fuerza mayor');
        }
        $cancelledBy = $party->value();

        $now = $this->clock->now();
        /** @var Result<CancelBookingOutput> $result */
        $result = $this->uow->run(function (Repositories $repositories) use ($input, $cancelledBy, $now): Result {
            $booking = $repositories->bookings->lockById($input->bookingId);
            if ($booking === null) {
                return Result::fail(ErrorCode::NotFound, 'La reserva no existe');
            }

            $payment = $repositories->payments->findApprovedFor($booking->id());
            $cancelled = $booking->cancel(new BookingCancellation(
                party: $cancelledBy,
                reason: $input->reason,
                gatewayFee: $payment->gatewayFee ?? Money::zero(),
                now: $now,
            ), $this->rules);
            if ($cancelled->isErr()) {
                return $cancelled;
            }

            $outcome = $cancelled->value()->outcome;
            $saved = $repositories->bookings->update($cancelled->value()->booking);

            if ($outcome instanceof RefundOutcome && ($outcome->refund->isPositive() || $outcome->allyCharge->isPositive())) {
                $repositories->refunds->create(new NewRefund(
                    id: $this->ids->uuid(),
                    bookingId: $saved->id(),
                    paymentId: $payment?->id,
                    amount: $outcome->refund,
                    reason: "cancelled_by_{$outcome->party->value}:{$outcome->tier->value}",
                    cancelledBy: $outcome->party,
                    gatewayFeeBorneBy: $outcome->gatewayFeeBearer,
                    allyCharge: $outcome->allyCharge,
                ));
            }
            if ($input->actor->isAdmin()) {
                $repositories->audit->record(new AuditEntry(
                    actorId: $input->actor->userId,
                    action: $input->reason === CancellationReason::ForceMajeure ? 'booking.force_majeure' : 'booking.cancel',
                    entity: 'booking',
                    entityId: $saved->props->folio,
                    detail: ['party' => $cancelledBy->value, 'outcome' => $outcome->kind()->value],
                ));
            }

            return Result::ok(new CancelBookingOutput($outcome, $saved->status()));
        });
        if ($result->isErr()) {
            return $result;
        }

        $outcome = $result->value()->outcome;
        if ($outcome->kind() !== OutcomeKind::Reschedule) {
            BestEffort::run($this->logger, 'bookingCancelled', function () use ($input, $outcome): void {
                $fresh = $this->queries->getViewById($input->bookingId);
                if ($fresh !== null) {
                    $this->notifier->bookingCancelled($fresh, $outcome instanceof RefundOutcome ? $outcome : null);
                }
            });
        }

        return $result;
    }

    /** @return Result<CancelledBy> */
    private function resolveParty(CancelBookingInput $input, Booking $booking, string $allyUserId): Result
    {
        $actor = $input->actor;
        if ($actor->isAdmin()) {
            return $input->onBehalfOf !== null
                ? Result::ok($input->onBehalfOf)
                : Result::fail(ErrorCode::Forbidden, 'El administrador debe indicar quién cancela');
        }
        if ($actor->userId === $booking->props->dinerId) {
            return Result::ok(CancelledBy::Diner);
        }
        if ($actor->userId === $allyUserId) {
            return Result::ok(CancelledBy::Ally);
        }

        return Result::fail(ErrorCode::Forbidden, 'No puedes cancelar esta reserva');
    }
}
