<?php

declare(strict_types=1);

namespace App\Application\UseCases\Bookings;

use App\Application\Errors\SlotTakenError;
use App\Application\Ports\BookingNotifier;
use App\Application\Ports\BookingRepository;
use App\Application\Ports\CheckoutRequest;
use App\Application\Ports\Clock;
use App\Application\Ports\PaymentGateway;
use App\Application\Ports\UnitOfWork;
use App\Application\ReadModels\BookingQueries;
use App\Application\UseCases\Bookings\Support\BookingAccess;
use App\Application\UseCases\Bookings\Support\BookingMutation;
use App\Application\UseCases\Support\BestEffort;
use App\Application\UseCases\Support\CheckoutLinks;
use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingStatus;
use App\Domain\Booking\Deadlines;
use App\Domain\Rules\BusinessRules;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\Result;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * El aliado acepta la solicitud: la fecha queda apartada y el comensal recibe un enlace de pago (RF-08, RF-10). Si la solicitud
 * trae alergias, el aliado debe confirmar que puede atenderlas (P-05, `allergies_not_confirmed`). El enlace se
 * crea antes de confirmar la transacción; si la pasarela falla no se acepta nada. Un enlace huérfano (si la transacción falla
 * después) simplemente vence solo.
 */
final readonly class AcceptBookingRequest
{
    public function __construct(
        private BookingRepository $bookings,
        private BookingQueries $queries,
        private PaymentGateway $gateway,
        private UnitOfWork $uow,
        private BookingNotifier $notifier,
        private CheckoutLinks $links,
        private Clock $clock,
        private LoggerInterface $logger,
        private BusinessRules $rules,
    ) {}

    /** @return Result<null> */
    public function execute(AcceptBookingRequestInput $input): Result
    {
        $now = $this->clock->now();

        $view = $this->queries->getViewById($input->bookingId);
        if ($view === null) {
            return Result::fail(ErrorCode::NotFound, 'La solicitud no existe');
        }
        if (! BookingAccess::canActAsAlly($input->actor, $view)) {
            return Result::fail(ErrorCode::Forbidden, 'No puedes responder esta solicitud');
        }

        $booking = $view->booking;
        $props = $booking->props;
        if ($booking->status() !== BookingStatus::Requested) {
            return Result::fail(ErrorCode::InvalidTransition, 'La solicitud ya no está pendiente');
        }
        if ($now > $props->acceptanceDeadline) {
            return Result::fail(ErrorCode::ResponseDeadlinePassed, 'El plazo para aceptar venció');
        }
        // Alergias sin confirmar (P-05): se rechaza antes de generar un enlace de pago.
        $allergies = $booking->requireAllergiesConfirmed($input->allergiesConfirmed);
        if ($allergies->isErr()) {
            return $allergies;
        }

        // Revisión previa del horario para no generar un cobro que no se podrá apartar.
        $clashes = $this->bookings->heldEvents($props->allyId, $props->startsAt, $props->endsAt, $booking->id());
        if ($clashes !== []) {
            return Result::fail(ErrorCode::SlotTaken, 'Ya tienes otro evento en ese horario');
        }

        $expiresAt = Deadlines::paymentDeadline($now, $props->startsAt, $this->rules);
        try {
            $checkout = $this->gateway->createCheckout(new CheckoutRequest(
                folio: $props->folio,
                title: 'ChefConnectMX · '.$view->package->name->es,
                total: $props->total,
                payerEmail: $view->diner->email,
                expiresAt: $expiresAt,
                notificationUrl: $this->links->notificationUrl(),
                backUrls: $this->links->returnUrls($props->folio, $view->diner->locale),
            ));
            $checkoutUrl = $checkout->url;
        } catch (Throwable $error) {
            $this->logger->error('No se pudo crear el enlace de pago', [
                'folio' => $props->folio,
                'error' => $error->getMessage(),
            ]);

            return Result::fail(ErrorCode::PaymentGatewayFailure, 'No se pudo crear el enlace de pago');
        }

        try {
            $accepted = BookingMutation::apply(
                $this->uow,
                $booking->id(),
                fn (Booking $current): Result => $current->accept($now, $checkoutUrl, $this->rules, $input->allergiesConfirmed),
            );
        } catch (SlotTakenError) {
            // La revisión de empalme del repositorio (con candado del aliado) es la última defensa contra aceptaciones simultáneas.
            return Result::fail(ErrorCode::SlotTaken, 'Ya tienes otro evento en ese horario');
        }
        if ($accepted->isErr()) {
            return $accepted;
        }

        BestEffort::run($this->logger, 'requestAccepted', function () use ($booking): void {
            $fresh = $this->queries->getViewById($booking->id());
            if ($fresh !== null) {
                $this->notifier->requestAccepted($fresh);
            }
        });

        return Result::ok(null);
    }
}
