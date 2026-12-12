<?php

declare(strict_types=1);

namespace App\Application\UseCases\Bookings;

use App\Application\Errors\PaymentGatewayError;
use App\Application\Ports\AuditEntry;
use App\Application\Ports\BookingNotifier;
use App\Application\Ports\Clock;
use App\Application\Ports\IncomingWebhook;
use App\Application\Ports\PaymentGateway;
use App\Application\Ports\PaymentWebhookVerifier;
use App\Application\Ports\Repositories;
use App\Application\Ports\UnitOfWork;
use App\Application\ReadModels\BookingQueries;
use App\Application\UseCases\Support\BestEffort;
use App\Domain\Payment\PaymentAction;
use App\Domain\Payment\PaymentPolicy;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\Result;
use Psr\Log\LoggerInterface;

/**
 * Procesa una notificación de la pasarela (RF-10).
 *
 * Reglas de seguridad no negociables:
 *  1. La firma se valida antes de hacer cualquier cosa.
 *  2. El estado del pago se consulta a la pasarela; el cuerpo de la notificación no se usa.
 *  3. Cada evento se aplica una sola vez, aunque llegue repetido (tabla `webhook_events` dentro de la misma transacción que
 *     confirma la reserva).
 *  4. El monto debe coincidir con el total calculado en el servidor.
 *  5. Un pago aprobado que no se puede aplicar nunca se descarta: queda como anomalía.
 */
final readonly class ProcessPaymentWebhook
{
    public function __construct(
        private PaymentWebhookVerifier $verifier,
        private PaymentGateway $gateway,
        private UnitOfWork $uow,
        private BookingQueries $queries,
        private BookingNotifier $notifier,
        private Clock $clock,
        private LoggerInterface $logger,
    ) {}

    /**
     * @return Result<WebhookOutcome>
     *
     * @throws PaymentGatewayError si la pasarela no responde: se propaga para que la pasarela reintente la notificación
     */
    public function execute(IncomingWebhook $webhook): Result
    {
        if (! $this->verifier->isAuthentic($webhook)) {
            $this->logger->warning('Webhook de pago rechazado: firma inválida');

            return Result::fail(ErrorCode::InvalidWebhookSignature, 'Firma de webhook inválida');
        }
        $paymentId = $this->verifier->paymentIdOf($webhook);
        if ($paymentId === null) {
            return Result::ok(WebhookOutcome::Ignored);
        }

        // Si la pasarela no responde, el error se propaga y ella reintentará la notificación.
        $payment = $this->gateway->getPayment($paymentId);
        $now = $this->clock->now();

        /** @var array{outcome: WebhookOutcome, confirmedBookingId: ?string} $result */
        $result = $this->uow->run(static function (Repositories $repositories) use ($payment, $now): array {
            $booking = $repositories->bookings->lockByFolio($payment->externalReference);
            if ($booking === null) {
                return ['outcome' => WebhookOutcome::UnknownBooking, 'confirmedBookingId' => null];
            }

            $isNew = $repositories->webhookEvents->registerOnce(
                $payment->provider,
                "payment:{$payment->providerPaymentId}:{$payment->status->value}",
            );
            if (! $isNew) {
                return ['outcome' => WebhookOutcome::Duplicate, 'confirmedBookingId' => null];
            }

            $approved = $repositories->payments->findApprovedFor($booking->id());
            $decision = PaymentPolicy::decideOutcome($booking, $payment, $approved?->providerPaymentId);

            if ($decision->action === PaymentAction::Confirm) {
                $confirmed = $booking->confirmPayment($now)->unwrap();
                $repositories->payments->upsert($booking->id(), $payment, null);
                $repositories->bookings->update($confirmed);

                return ['outcome' => WebhookOutcome::Confirmed, 'confirmedBookingId' => $booking->id()];
            }

            if ($decision->action === PaymentAction::Flag) {
                $repositories->payments->upsert($booking->id(), $payment, $decision->anomaly);
                $repositories->audit->record(new AuditEntry(
                    actorId: null,
                    action: 'payment.anomaly',
                    entity: 'booking',
                    entityId: $booking->props->folio,
                    detail: [
                        'anomaly' => $decision->anomaly?->value,
                        'providerPaymentId' => $payment->providerPaymentId,
                        'amountCents' => $payment->amount->cents,
                        'expectedCents' => $booking->props->total->cents,
                    ],
                ));

                return ['outcome' => WebhookOutcome::Flagged, 'confirmedBookingId' => null];
            }

            // PaymentAction::Ignore: se registra lo que reportó la pasarela y no se toca la reserva.
            $repositories->payments->upsert($booking->id(), $payment, null);

            return ['outcome' => WebhookOutcome::Ignored, 'confirmedBookingId' => null];
        });

        if ($result['outcome'] === WebhookOutcome::UnknownBooking) {
            $this->logger->warning('Pago sin reserva asociada', ['externalReference' => $payment->externalReference]);
        }
        if ($result['outcome'] === WebhookOutcome::Flagged) {
            $this->logger->error('Pago aprobado que requiere revisión manual', ['externalReference' => $payment->externalReference]);
        }

        $confirmedId = $result['confirmedBookingId'];
        if ($confirmedId !== null) {
            BestEffort::run($this->logger, 'paymentConfirmed', function () use ($confirmedId): void {
                $view = $this->queries->getViewById($confirmedId);
                if ($view !== null) {
                    $this->notifier->paymentConfirmed($view);
                }
            });
        }

        return Result::ok($result['outcome']);
    }
}
