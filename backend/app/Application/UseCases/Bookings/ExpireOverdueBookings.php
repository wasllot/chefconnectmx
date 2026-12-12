<?php

declare(strict_types=1);

namespace App\Application\UseCases\Bookings;

use App\Application\Ports\BookingNotifier;
use App\Application\Ports\BookingRepository;
use App\Application\Ports\Clock;
use App\Application\Ports\UnitOfWork;
use App\Application\ReadModels\BookingQueries;
use App\Application\ReadModels\CatalogReader;
use App\Application\UseCases\Bookings\Support\Alternatives;
use App\Application\UseCases\Bookings\Support\BookingMutation;
use App\Application\UseCases\Support\BestEffort;
use App\Domain\Booking\Booking;
use App\Domain\Shared\Result;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Cierra sin cobro las solicitudes que el aliado no respondió y las aceptaciones que el comensal no pagó a tiempo (RF-08,
 * RF-10). Libera la fecha y recomienda aliados alternativos. Pensado para ejecutarse cada pocos minutos (planificador de
 * Laravel: `bookings:expire-overdue`). Es idempotente: ejecutarlo dos veces seguidas no vence nada dos veces.
 */
final readonly class ExpireOverdueBookings
{
    private const BATCH_SIZE = 100;

    public function __construct(
        private BookingRepository $bookings,
        private BookingQueries $queries,
        private UnitOfWork $uow,
        private Clock $clock,
        private LoggerInterface $logger,
        private CatalogReader $catalog,
        private BookingNotifier $notifier,
    ) {}

    /** @return array{expired: int} */
    public function execute(): array
    {
        $now = $this->clock->now();
        $expired = 0;

        foreach ($this->bookings->findOverdue($now, self::BATCH_SIZE) as $overdue) {
            try {
                $result = BookingMutation::apply(
                    $this->uow,
                    $overdue->id(),
                    static fn (Booking $booking): Result => $booking->expire($now),
                );
                // Si otro proceso ya la movió (p. ej. el pago llegó justo ahora), se omite sin error.
                if ($result->isErr()) {
                    continue;
                }
                $expired++;
                BestEffort::run($this->logger, 'requestExpired', function () use ($overdue): void {
                    $view = $this->queries->getViewById($overdue->id());
                    if ($view !== null) {
                        $this->notifier->requestExpired($view, Alternatives::find($this->catalog, $view));
                    }
                });
            } catch (Throwable $error) {
                $this->logger->error('Fallo al vencer una reserva', [
                    'bookingId' => $overdue->id(),
                    'error' => $error->getMessage(),
                ]);
            }
        }

        return ['expired' => $expired];
    }
}
