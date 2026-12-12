<?php

declare(strict_types=1);

namespace App\Application\UseCases\Bookings;

use App\Application\Errors\SlotTakenError;
use App\Application\Ports\BookingNotifier;
use App\Application\Ports\BookingRepository;
use App\Application\Ports\Clock;
use App\Application\Ports\UnitOfWork;
use App\Application\ReadModels\BookingQueries;
use App\Application\ReadModels\CatalogReader;
use App\Application\UseCases\Bookings\Support\BookingAccess;
use App\Application\UseCases\Bookings\Support\BookingMutation;
use App\Application\UseCases\Support\BestEffort;
use App\Domain\Booking\Booking;
use App\Domain\Booking\RescheduleInput;
use App\Domain\Catalog\AvailabilityPolicy;
use App\Domain\Rules\BusinessRules;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\MexicoTime;
use App\Domain\Shared\Result;
use Psr\Log\LoggerInterface;

/**
 * Reprogramación sin costo por fuerza mayor (RF-11): el administrador la concede (`CancelBooking` con `force_majeure`) y el
 * comensal elige una nueva fecha dentro de la ventana de 6 meses. La nueva fecha debe respetar el horario, los bloqueos y los
 * empalmes del aliado; el repositorio (con el candado del aliado) impide que dos eventos se empalmen.
 */
final readonly class RescheduleBooking
{
    public function __construct(
        private BookingQueries $queries,
        private CatalogReader $catalog,
        private BookingRepository $bookings,
        private UnitOfWork $uow,
        private BookingNotifier $notifier,
        private Clock $clock,
        private LoggerInterface $logger,
        private BusinessRules $rules,
    ) {}

    /** @return Result<null> */
    public function execute(RescheduleBookingInput $input): Result
    {
        $now = $this->clock->now();

        $view = $this->queries->getViewById($input->bookingId);
        if ($view === null) {
            return Result::fail(ErrorCode::NotFound, 'La reserva no existe');
        }
        if (! BookingAccess::canActAsDiner($input->actor, $view)) {
            return Result::fail(ErrorCode::Forbidden, 'No puedes reprogramar esta reserva');
        }

        $props = $view->booking->props;
        $context = $this->catalog->getBookingContext($props->allyId, $props->packageId);
        if ($context === null) {
            return Result::fail(ErrorCode::PackageNotBookable, 'El paquete ya no está disponible');
        }
        $durationMinutes = $context->package->durationMinutes;

        $endsAt = MexicoTime::addMinutes($input->newStartsAt, $durationMinutes);
        $weekStart = MexicoTime::startOfLocalWeek($input->newStartsAt);
        $held = $this->bookings->heldEvents($props->allyId, $weekStart, MexicoTime::addDays($weekStart, 7), $input->bookingId);
        $hosting = AvailabilityPolicy::canHostEvent($context->ally->availability, $input->newStartsAt, $endsAt, $held);
        if ($hosting->isErr()) {
            return $hosting;
        }

        try {
            $moved = BookingMutation::apply(
                $this->uow,
                $input->bookingId,
                fn (Booking $booking): Result => $booking->reschedule(
                    new RescheduleInput($input->newStartsAt, $durationMinutes, $now),
                    $this->rules,
                ),
            );
        } catch (SlotTakenError) {
            return Result::fail(ErrorCode::SlotTaken, 'Ese horario ya está apartado');
        }
        if ($moved->isErr()) {
            return $moved;
        }

        BestEffort::run($this->logger, 'bookingRescheduled', function () use ($input): void {
            $fresh = $this->queries->getViewById($input->bookingId);
            if ($fresh !== null) {
                $this->notifier->bookingRescheduled($fresh);
            }
        });

        return Result::ok(null);
    }
}
