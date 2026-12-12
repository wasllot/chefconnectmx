<?php

declare(strict_types=1);

namespace Tests\Integration\Bookings;

use App\Application\Ports\BookingRepository;
use App\Application\Ports\RefundRecord;
use App\Application\Ports\RefundRepository;
use App\Application\ReadModels\BookingQueries;
use App\Application\ReadModels\BookingView;
use App\Application\UseCases\Bookings\AcceptBookingRequest;
use App\Application\UseCases\Bookings\AcceptBookingRequestInput;
use App\Application\UseCases\Bookings\ProcessPaymentWebhook;
use App\Application\UseCases\Bookings\SubmitBookingRequest;
use App\Application\UseCases\Bookings\SubmitBookingRequestInput;
use App\Application\UseCases\Bookings\SubmitBookingRequestOutput;
use App\Application\UseCases\Bookings\WebhookOutcome;
use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingSelection;
use App\Domain\Shared\MexicoTime;
use App\Domain\Shared\Result;
use DateTimeImmutable;
use RuntimeException;
use Tests\IntegrationTestCase;
use Tests\Support\Fakes\ExternalFakes;
use Tests\Support\Fakes\FakeWebhookVerifier;
use Tests\Support\Time;
use Tests\Support\World;

/**
 * Base de las pruebas de reservas y pagos (equivale a `tests/support/harness.ts`): la aplicación real (casos de uso resueltos por
 * el contenedor + MySQL) con dobles solo de lo externo (pasarela, verificador de webhook, correo…), el escenario base `World` y
 * los atajos `submit`, `submitAndAccept` y `submitAcceptAndPay`. Las pruebas HTTP de `tests/Feature/Bookings` también la usan.
 */
abstract class BookingTestCase extends IntegrationTestCase
{
    protected ExternalFakes $fakes;

    protected World $world;

    protected function setUp(): void
    {
        parent::setUp();

        // La versión de los T&C que acepta el comensal (la toma `SubmitBookingRequest` de la configuración).
        config(['chefconnect.terms_version' => 'terms-test']);
        $this->fakes = ExternalFakes::bind($this->app);
        $this->world = $this->seedWorld();
    }

    /**
     * Un caso de uso (u otro servicio) armado por el contenedor, con los dobles enlazados en esta prueba.
     *
     * @template T of object
     *
     * @param  class-string<T>  $class
     * @return T
     */
    protected function make(string $class): object
    {
        return $this->app->make($class);
    }

    /** Instante de "las `$time` horas locales" del día que queda `$days` días después de `$from` (por omisión, NOW). */
    protected function localAt(int|float $days, string $time = '19:00', ?DateTimeImmutable $from = null): DateTimeImmutable
    {
        $target = Time::daysFromNow($days, $from);
        $instant = MexicoTime::fromLocalDateTime(MexicoTime::toLocalDateTime($target)->date, $time);
        if ($instant === null) {
            throw new RuntimeException('fecha inválida');
        }

        return $instant;
    }

    /**
     * Solicitud válida por defecto (6 comensales = $7,800); cada prueba sobrescribe lo que le interesa.
     *
     * @param  array<string, mixed>  $overrides  Propiedades de `SubmitBookingRequestInput` por nombre.
     */
    protected function validRequest(array $overrides = []): SubmitBookingRequestInput
    {
        $defaults = [
            'dinerId' => $this->world->dinerId,
            'allyId' => $this->world->allyId,
            'packageId' => $this->world->packageId,
            'zoneId' => $this->world->zoneId,
            'startsAt' => $this->localAt(30),
            'address' => 'Calle del Mar 12, Sayulita',
            'guests' => 6,
            'selections' => [
                new BookingSelection($this->world->mainCourseId, $this->world->mainDishIds[0]),
                new BookingSelection($this->world->dessertCourseId, $this->world->dessertDishIds[1]),
            ],
            'dietaryRestrictions' => null,
            'hasHealthRestrictions' => false,
            'healthConsent' => false,
            'notes' => null,
            'invoice' => null,
            'acceptedTerms' => true,
        ];

        return new SubmitBookingRequestInput(...[...$defaults, ...$overrides]);
    }

    /**
     * Crea una solicitud y devuelve sus identificadores (falla la prueba si no es válida).
     *
     * @param  array<string, mixed>  $overrides
     */
    protected function submit(array $overrides = []): SubmitBookingRequestOutput
    {
        $result = $this->make(SubmitBookingRequest::class)->execute($this->validRequest($overrides));
        if ($result->isErr()) {
            $this->fail("la solicitud debía ser válida: {$result->error()->errorCode->value} {$result->error()->getMessage()}");
        }

        return $result->value();
    }

    /**
     * Lleva una reserva hasta "aceptada".
     *
     * @param  array<string, mixed>  $overrides
     */
    protected function submitAndAccept(array $overrides = []): SubmitBookingRequestOutput
    {
        $created = $this->submit($overrides);
        $accepted = $this->make(AcceptBookingRequest::class)->execute(
            new AcceptBookingRequestInput($created->bookingId, $this->world->actors['ally']),
        );
        if ($accepted->isErr()) {
            $this->fail("la aceptación debía ser válida: {$accepted->error()->errorCode->value}");
        }

        return $created;
    }

    /**
     * Lleva una reserva hasta "pagada y confirmada" simulando el webhook de Mercado Pago.
     *
     * @param  array<string, mixed>  $overrides
     */
    protected function submitAcceptAndPay(array $overrides = []): SubmitBookingRequestOutput
    {
        $created = $this->submitAndAccept($overrides);
        $this->fakes->gateway->givenPayment(
            externalReference: $created->folio,
            providerPaymentId: "MP-{$created->folio}",
            amount: $this->booking($created->bookingId)->props->total,
        );
        $result = $this->make(ProcessPaymentWebhook::class)->execute(FakeWebhookVerifier::webhookFor("MP-{$created->folio}"));
        if ($result->isErr() || $result->value() !== WebhookOutcome::Confirmed) {
            $this->fail('el pago debía confirmarse');
        }

        return $created;
    }

    /** La reserva tal como está guardada (falla la prueba si no existe). */
    protected function booking(string $bookingId): Booking
    {
        return $this->make(BookingRepository::class)->findById($bookingId) ?? $this->fail("No existe la reserva {$bookingId}");
    }

    protected function bookingView(string $bookingId): BookingView
    {
        return $this->make(BookingQueries::class)->getViewById($bookingId) ?? $this->fail("No existe la reserva {$bookingId}");
    }

    /** @return list<RefundRecord> */
    protected function pendingRefunds(): array
    {
        return $this->make(RefundRepository::class)->findPending();
    }

    /**
     * `'ok'` o el código del error (como el `failureCode`/`code` de las pruebas del TS).
     *
     * @param  Result<mixed>  $result
     */
    protected static function code(Result $result): string
    {
        return $result->isOk() ? 'ok' : $result->error()->errorCode->value;
    }
}
