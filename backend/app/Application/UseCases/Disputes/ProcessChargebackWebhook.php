<?php

declare(strict_types=1);

namespace App\Application\UseCases\Disputes;

use App\Application\Errors\PaymentGatewayError;
use App\Application\Ports\AuditEntry;
use App\Application\Ports\Clock;
use App\Application\Ports\IdGenerator;
use App\Application\Ports\IncomingWebhook;
use App\Application\Ports\PaymentWebhookVerifier;
use App\Application\Ports\Repositories;
use App\Application\Ports\Risk\ChargebackGateway;
use App\Application\Ports\Risk\ChargebackWebhookReader;
use App\Application\Ports\Risk\NewDispute;
use App\Application\Ports\Risk\RiskNotifier;
use App\Application\Ports\UnitOfWork;
use App\Application\ReadModels\BookingQueries;
use App\Application\UseCases\Claims\ClaimRecipients;
use App\Application\UseCases\Support\BestEffort;
use App\Domain\Risk\ChargebackSnapshot;
use App\Domain\Risk\DisputePolicy;
use App\Domain\Rules\RiskRules;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\Result;
use DateTimeImmutable;
use Psr\Log\LoggerInterface;

/**
 * Aviso de contracargo de la pasarela (M-04). Mismas reglas que el webhook de pagos:
 *
 *  1. La firma se valida antes de nada (`PaymentWebhookVerifier`).
 *  2. El contracargo se consulta a la pasarela; el cuerpo de la notificación no se usa.
 *  3. Cada evento se aplica una sola vez (`webhook_events`, en la misma transacción).
 *  4. Un contracargo que no se puede asociar a un pago nuestro NO se descarta: queda registrado como anomalía.
 *
 * Al abrirse retiene el pago al aliado de esa reserva (mientras la disputa siga en curso `RegisterPayout` no la liquida) y avisa al
 * equipo y al aliado. La fecha límite es de `RiskRules::$disputeResponseDays` días corridos o la de la pasarela si es menor.
 */
final readonly class ProcessChargebackWebhook
{
    public function __construct(
        private PaymentWebhookVerifier $verifier,
        private ChargebackWebhookReader $reader,
        private ChargebackGateway $gateway,
        private UnitOfWork $uow,
        private BookingQueries $queries,
        private RiskNotifier $notifier,
        private Clock $clock,
        private IdGenerator $ids,
        private LoggerInterface $logger,
        private RiskRules $rules,
    ) {}

    /** ¿Es una notificación de contracargo? (el endpoint del webhook es el mismo que el de pagos). */
    public function handles(IncomingWebhook $webhook): bool
    {
        return $this->reader->chargebackIdOf($webhook) !== null;
    }

    /**
     * @return Result<ChargebackOutcome>
     *
     * @throws PaymentGatewayError si la pasarela no responde: se propaga para que reintente la notificación
     */
    public function execute(IncomingWebhook $webhook): Result
    {
        if (! $this->verifier->isAuthentic($webhook)) {
            $this->logger->warning('Webhook de contracargo rechazado: firma inválida');

            return Result::fail(ErrorCode::InvalidWebhookSignature, 'Firma de webhook inválida');
        }
        $chargebackId = $this->reader->chargebackIdOf($webhook);
        if ($chargebackId === null) {
            return Result::ok(ChargebackOutcome::Ignored);
        }

        $snapshot = $this->gateway->getChargeback($chargebackId);
        $now = $this->clock->now();

        /** @var array{outcome: ChargebackOutcome, bookingId: ?string, deadline: ?DateTimeImmutable} $result */
        $result = $this->uow->run(fn (Repositories $r): array => $this->apply($r, $snapshot, $now));

        $outcome = $result['outcome'];
        if ($outcome === ChargebackOutcome::Unmatched) {
            $this->logger->error('Contracargo sobre un pago desconocido', ['chargebackId' => $snapshot->providerChargebackId]);
        }
        $deadline = $result['deadline'];
        if (($outcome === ChargebackOutcome::Opened || $outcome === ChargebackOutcome::Unmatched) && $deadline !== null) {
            $bookingId = $result['bookingId'];
            BestEffort::run($this->logger, 'disputeOpened', function () use ($bookingId, $snapshot, $deadline): void {
                $view = $bookingId === null ? null : $this->queries->getViewById($bookingId);
                $this->notifier->disputeOpened(
                    $view?->booking->props->folio,
                    $snapshot->amount,
                    $deadline,
                    $view === null ? null : ClaimRecipients::ally($view),
                );
            });
        }

        return Result::ok($outcome);
    }

    /** @return array{outcome: ChargebackOutcome, bookingId: ?string, deadline: ?DateTimeImmutable} */
    private function apply(Repositories $r, ChargebackSnapshot $snapshot, DateTimeImmutable $now): array
    {
        $payment = null;
        foreach ($snapshot->providerPaymentIds as $providerPaymentId) {
            $payment = $r->disputes->findPayment($snapshot->provider, $providerPaymentId);
            if ($payment !== null) {
                break;
            }
        }
        // Se bloquea la reserva: el contracargo y una liquidación simultánea no se cruzan.
        $booking = $payment === null ? null : $r->bookings->lockById($payment->bookingId);

        $isNew = $r->webhookEvents->registerOnce(
            $snapshot->provider,
            "chargeback:{$snapshot->providerChargebackId}:".($snapshot->providerStatus ?? 'unknown'),
        );
        if (! $isNew) {
            return ['outcome' => ChargebackOutcome::Duplicate, 'bookingId' => null, 'deadline' => null];
        }

        $existing = $r->disputes->findByProviderId($snapshot->provider, $snapshot->providerChargebackId);
        if ($existing !== null) {
            $r->disputes->updateFromProvider($existing->id, $snapshot->providerStatus, $snapshot->raw, $now);
            $r->audit->record(new AuditEntry(
                actorId: null,
                action: 'dispute.update',
                entity: 'dispute',
                entityId: $existing->id,
                detail: ['providerStatus' => $snapshot->providerStatus],
            ));

            return ['outcome' => ChargebackOutcome::Updated, 'bookingId' => $existing->bookingId, 'deadline' => null];
        }

        $openedAt = $snapshot->createdAt < $now ? $snapshot->createdAt : $now;
        $deadline = DisputePolicy::deadline($openedAt, $snapshot->documentationDeadline, $this->rules);
        $disputeId = $this->ids->uuid();
        $r->disputes->create(new NewDispute(
            id: $disputeId,
            bookingId: $booking?->id(),
            paymentId: $booking === null ? null : $payment?->paymentId,
            provider: $snapshot->provider,
            providerDisputeId: $snapshot->providerChargebackId,
            providerPaymentId: $snapshot->providerPaymentIds[0] ?? null,
            providerStatus: $snapshot->providerStatus,
            amount: $snapshot->amount,
            currency: $snapshot->currency,
            reason: $snapshot->reason,
            openedAt: $openedAt,
            deadlineAt: $deadline,
            raw: $snapshot->raw,
        ));
        $r->audit->record(new AuditEntry(
            actorId: null,
            action: $booking === null ? 'dispute.unmatched' : 'dispute.open',
            entity: $booking === null ? 'dispute' : 'booking',
            entityId: $booking === null ? $disputeId : $booking->props->folio,
            detail: [
                'disputeId' => $disputeId,
                'providerChargebackId' => $snapshot->providerChargebackId,
                'providerPaymentIds' => $snapshot->providerPaymentIds,
                'amountCents' => $snapshot->amount->cents,
                'deadline' => $deadline->format('Y-m-d\TH:i:s.v\Z'),
            ],
        ));

        return [
            'outcome' => $booking === null ? ChargebackOutcome::Unmatched : ChargebackOutcome::Opened,
            'bookingId' => $booking?->id(),
            'deadline' => $deadline,
        ];
    }
}
