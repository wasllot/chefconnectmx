<?php

declare(strict_types=1);

namespace App\Application\UseCases\Bookings;

use App\Application\Ports\BookingNotifier;
use App\Application\Ports\BookingRepository;
use App\Application\Ports\Clock;
use App\Application\Ports\UnitOfWork;
use App\Application\ReadModels\BookingQueries;
use App\Application\UseCases\Bookings\Support\BookingMutation;
use App\Application\UseCases\Support\BestEffort;
use App\Domain\Booking\Booking;
use App\Domain\Shared\Result;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Marca como concluidas las reservas cuyo servicio ya terminó e invita al comensal a reseñar. Pensado para el planificador
 * (`bookings:complete-finished`); idempotente.
 */
final readonly class CompleteFinishedBookings
{
    private const BATCH_SIZE = 100;

    public function __construct(
        private BookingRepository $bookings,
        private BookingQueries $queries,
        private UnitOfWork $uow,
        private Clock $clock,
        private LoggerInterface $logger,
        private BookingNotifier $notifier,
    ) {}

    /** @return array{completed: int} */
    public function execute(): array
    {
        $now = $this->clock->now();
        $completed = 0;

        foreach ($this->bookings->findFinished($now, self::BATCH_SIZE) as $finished) {
            try {
                $result = BookingMutation::apply(
                    $this->uow,
                    $finished->id(),
                    static fn (Booking $booking): Result => $booking->complete($now),
                );
                if ($result->isErr()) {
                    continue;
                }
                $completed++;
                BestEffort::run($this->logger, 'serviceCompleted', function () use ($finished): void {
                    $view = $this->queries->getViewById($finished->id());
                    if ($view !== null) {
                        $this->notifier->serviceCompleted($view);
                    }
                });
            } catch (Throwable $error) {
                $this->logger->error('Fallo al concluir una reserva', [
                    'bookingId' => $finished->id(),
                    'error' => $error->getMessage(),
                ]);
            }
        }

        return ['completed' => $completed];
    }
}
