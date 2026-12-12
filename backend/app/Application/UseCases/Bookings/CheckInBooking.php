<?php

declare(strict_types=1);

namespace App\Application\UseCases\Bookings;

use App\Application\Ports\BookingNotifier;
use App\Application\Ports\Clock;
use App\Application\Ports\UnitOfWork;
use App\Application\ReadModels\BookingQueries;
use App\Application\UseCases\Bookings\Support\BookingMutation;
use App\Application\UseCases\Support\BestEffort;
use App\Application\UserRole;
use App\Domain\Booking\Booking;
use App\Domain\Booking\CheckInStep;
use App\Domain\Rules\BusinessRules;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\InvariantError;
use App\Domain\Shared\Result;
use Psr\Log\LoggerInterface;

/**
 * Check-in del aliado (A-04): «Confirmar asistencia», «Voy en camino», «Inicié» y «Terminé», con hora. Solo el aliado de la
 * reserva (ni el administrador: es evidencia de lo que hizo el aliado); las reglas de estado, orden y ventana son del dominio
 * (`Booking::checkIn`). Bloquea la reserva mientras escribe. Al marcar «Voy en camino» por primera vez se avisa al comensal
 * (mejor esfuerzo).
 */
final readonly class CheckInBooking
{
    public function __construct(
        private BookingQueries $queries,
        private UnitOfWork $uow,
        private BookingNotifier $notifier,
        private Clock $clock,
        private LoggerInterface $logger,
        private BusinessRules $rules,
    ) {}

    /** @return Result<CheckInBookingOutput> */
    public function execute(CheckInBookingInput $input): Result
    {
        $view = $this->queries->getViewById($input->bookingId);
        if ($view === null) {
            return Result::fail(ErrorCode::NotFound, 'La reserva no existe');
        }
        if ($input->actor->role !== UserRole::Ally || $input->actor->userId !== $view->ally->userId) {
            return Result::fail(ErrorCode::Forbidden, 'Solo el aliado de la reserva puede hacer su check-in');
        }

        $now = $this->clock->now();
        $alreadyMarked = false;
        $saved = BookingMutation::apply(
            $this->uow,
            $view->booking->id(),
            function (Booking $current) use ($input, $now, &$alreadyMarked): Result {
                $alreadyMarked = $current->checkInAt($input->step) !== null;

                return $current->checkIn($input->step, $now, $this->rules);
            },
        );
        if ($saved->isErr()) {
            return $saved;
        }
        $booking = $saved->value();
        $at = $booking->checkInAt($input->step) ?? throw new InvariantError('El check-in no quedó registrado');

        // Solo la primera vez (un segundo toque conserva la hora original y no vuelve a avisar).
        if ($input->step === CheckInStep::OnTheWay && ! $alreadyMarked) {
            BestEffort::run($this->logger, 'allyOnTheWay', function () use ($booking): void {
                $fresh = $this->queries->getViewById($booking->id());
                if ($fresh !== null) {
                    $this->notifier->allyOnTheWay($fresh);
                }
            });
        }

        return Result::ok(new CheckInBookingOutput($input->step, $at, $booking));
    }
}
