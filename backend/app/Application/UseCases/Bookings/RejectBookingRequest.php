<?php

declare(strict_types=1);

namespace App\Application\UseCases\Bookings;

use App\Application\Ports\BookingNotifier;
use App\Application\Ports\Clock;
use App\Application\Ports\UnitOfWork;
use App\Application\ReadModels\BookingQueries;
use App\Application\ReadModels\CatalogReader;
use App\Application\UseCases\Bookings\Support\Alternatives;
use App\Application\UseCases\Bookings\Support\BookingAccess;
use App\Application\UseCases\Bookings\Support\BookingMutation;
use App\Application\UseCases\Support\BestEffort;
use App\Domain\Booking\Booking;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\Result;
use Psr\Log\LoggerInterface;

/** El aliado rechaza la solicitud: se cierra sin cobro y se recomiendan aliados alternativos (RF-09). */
final readonly class RejectBookingRequest
{
    public function __construct(
        private BookingQueries $queries,
        private CatalogReader $catalog,
        private UnitOfWork $uow,
        private BookingNotifier $notifier,
        private Clock $clock,
        private LoggerInterface $logger,
    ) {}

    /** @return Result<null> */
    public function execute(RejectBookingRequestInput $input): Result
    {
        $view = $this->queries->getViewById($input->bookingId);
        if ($view === null) {
            return Result::fail(ErrorCode::NotFound, 'La solicitud no existe');
        }
        if (! BookingAccess::canActAsAlly($input->actor, $view)) {
            return Result::fail(ErrorCode::Forbidden, 'No puedes responder esta solicitud');
        }

        $now = $this->clock->now();
        $rejected = BookingMutation::apply(
            $this->uow,
            $input->bookingId,
            static fn (Booking $booking): Result => $booking->reject($now, $input->reason),
        );
        if ($rejected->isErr()) {
            return $rejected;
        }

        BestEffort::run($this->logger, 'requestRejected', function () use ($input): void {
            $fresh = $this->queries->getViewById($input->bookingId);
            if ($fresh !== null) {
                $this->notifier->requestRejected($fresh, Alternatives::find($this->catalog, $fresh));
            }
        });

        return Result::ok(null);
    }
}
