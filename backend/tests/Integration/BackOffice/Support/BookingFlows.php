<?php

declare(strict_types=1);

namespace Tests\Integration\BackOffice\Support;

use App\Application\Actor;
use App\Application\Ports\BookingRepository;
use App\Application\UseCases\Bookings\AcceptBookingRequest;
use App\Application\UseCases\Bookings\AcceptBookingRequestInput;
use App\Application\UseCases\Bookings\CancelBooking;
use App\Application\UseCases\Bookings\CancelBookingInput;
use App\Application\UseCases\Bookings\CompleteFinishedBookings;
use App\Application\UseCases\Bookings\ExecuteRefund;
use App\Application\UseCases\Bookings\ExecuteRefundInput;
use App\Application\UseCases\Bookings\ProcessPaymentWebhook;
use App\Application\UseCases\Bookings\SubmitBookingRequest;
use App\Application\UseCases\Bookings\SubmitBookingRequestInput;
use App\Application\UseCases\Bookings\SubmitBookingRequestOutput;
use App\Application\UseCases\Bookings\WebhookOutcome;
use App\Domain\Booking\BookingSelection;
use App\Domain\Booking\CancellationReason;
use App\Domain\Shared\MexicoTime;
use App\Domain\Shared\Result;
use DateTimeImmutable;
use RuntimeException;
use Tests\Support\Fakes\FakeGateway;
use Tests\Support\Fakes\FakeWebhookVerifier;
use Tests\Support\FixedClock;
use Tests\Support\Time;
use Tests\Support\World;

/**
 * Flujos de reserva que las pruebas de administración y postventa necesitan como escenario (equivalen a `validRequest`,
 * `submitAcceptAndPay`, `completeFinishedBookings`, `cancelBooking`, `executeRefund` y `processPaymentWebhook` del arnés del TS).
 * Como en el TS, se ejecutan los casos de uso reales del área de reservas y pagos.
 *
 * @property World $world
 * @property FakeGateway $gateway
 * @property FixedClock $clock
 */
trait BookingFlows
{
    /** Instante de las `$time` horas locales del día que queda `$days` días después de "ahora" (`localAt` del TS). */
    protected static function localAt(int $days, string $time = '19:00'): DateTimeImmutable
    {
        $date = MexicoTime::toLocalDateTime(Time::daysFromNow($days))->date;

        return MexicoTime::fromLocalDateTime($date, $time) ?? throw new RuntimeException('fecha inválida');
    }

    /**
     * Solicitud válida por defecto (6 comensales = $7,800) de Valeria a Mariana (`validRequest` + `submitBookingRequest`).
     *
     * @return Result<array{bookingId: string, folio: string}>
     */
    protected function requestBooking(?DateTimeImmutable $startsAt = null, int $guests = 6): Result
    {
        return $this->service(SubmitBookingRequest::class)->execute(new SubmitBookingRequestInput(
            dinerId: $this->world->dinerId,
            allyId: $this->world->allyId,
            packageId: $this->world->packageId,
            zoneId: $this->world->zoneId,
            startsAt: $startsAt ?? self::localAt(30),
            address: 'Calle del Mar 12, Sayulita',
            guests: $guests,
            selections: [
                new BookingSelection($this->world->mainCourseId, $this->world->mainDishIds[0]),
                new BookingSelection($this->world->dessertCourseId, $this->world->dessertDishIds[1]),
            ],
            dietaryRestrictions: null,
            hasHealthRestrictions: false,
            healthConsent: false,
            notes: null,
            invoice: null,
            acceptedTerms: true,
        ))->map(static fn (SubmitBookingRequestOutput $created): array => [
            'bookingId' => $created->bookingId,
            'folio' => $created->folio,
        ]);
    }

    /**
     * Lleva una reserva hasta "pagada y confirmada" (`submitAcceptAndPay` del TS): solicitud, aceptación de la aliada y el webhook
     * de un pago aprobado por el total.
     *
     * @return array{bookingId: string, folio: string}
     */
    protected function submitAcceptAndPay(?DateTimeImmutable $startsAt = null): array
    {
        $created = $this->requestBooking($startsAt)->unwrap();
        $this->service(AcceptBookingRequest::class)
            ->execute(new AcceptBookingRequestInput($created['bookingId'], $this->world->actors['ally']))
            ->unwrap();

        $booking = $this->service(BookingRepository::class)->findById($created['bookingId']) ?? throw new RuntimeException('falta la reserva');
        $this->gateway->givenPayment(
            externalReference: $created['folio'],
            providerPaymentId: "MP-{$created['folio']}",
            amount: $booking->props->total,
        );
        if ($this->processPayment("MP-{$created['folio']}") !== 'confirmed') {
            throw new RuntimeException('el pago debía confirmarse');
        }

        return $created;
    }

    /**
     * Reserva pagada ($7,800: el aliado recibe $6,396) y la hora en que termina su servicio.
     *
     * @return array{bookingId: string, folio: string, endsAt: DateTimeImmutable}
     */
    protected function paidBooking(?DateTimeImmutable $startsAt = null): array
    {
        $created = $this->submitAcceptAndPay($startsAt ?? self::localAt(30));
        $booking = $this->service(BookingRepository::class)->findById($created['bookingId']) ?? throw new RuntimeException('falta la reserva');

        return [...$created, 'endsAt' => $booking->props->endsAt];
    }

    /**
     * Reserva pagada cuyo servicio ya terminó y quedó concluida.
     *
     * @return array{bookingId: string, folio: string, endsAt: DateTimeImmutable}
     */
    protected function completedBooking(?DateTimeImmutable $startsAt = null): array
    {
        $created = $this->paidBooking($startsAt);
        $this->clock->set(MexicoTime::addMinutes($created['endsAt'], 1));
        $this->completeFinishedBookings();

        return $created;
    }

    /** Webhook firmado de un pago que la pasarela simulada ya conoce. Devuelve el desenlace (`confirmed`, `flagged`…). */
    protected function processPayment(string $providerPaymentId): string
    {
        $outcome = $this->service(ProcessPaymentWebhook::class)
            ->execute(FakeWebhookVerifier::webhookFor($providerPaymentId))
            ->unwrap();

        return $outcome instanceof WebhookOutcome ? $outcome->value : throw new RuntimeException('desenlace inesperado');
    }

    protected function completeFinishedBookings(): void
    {
        $this->service(CompleteFinishedBookings::class)->execute();
    }

    protected function cancelBooking(string $bookingId, Actor $actor, CancellationReason $reason = CancellationReason::Standard): void
    {
        $this->service(CancelBooking::class)->execute(new CancelBookingInput($bookingId, $actor, $reason))->unwrap();
    }

    /** @return Result<mixed> */
    protected function executeRefund(string $refundId, Actor $actor): Result
    {
        return $this->service(ExecuteRefund::class)->execute(new ExecuteRefundInput($refundId, $actor));
    }

    /**
     * Servicio del contenedor tipado.
     *
     * @template T of object
     *
     * @param  class-string<T>  $abstract
     * @return T
     */
    abstract protected function service(string $abstract): object;
}
