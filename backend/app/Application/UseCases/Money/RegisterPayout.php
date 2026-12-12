<?php

declare(strict_types=1);

namespace App\Application\UseCases\Money;

use App\Application\Ports\AccountNotifier;
use App\Application\Ports\AuditEntry;
use App\Application\Ports\Clock;
use App\Application\Ports\IdGenerator;
use App\Application\Ports\NewPayout;
use App\Application\Ports\Recipient;
use App\Application\Ports\Repositories;
use App\Application\Ports\UnitOfWork;
use App\Application\Ports\UserDirectory;
use App\Application\UseCases\PayoutRisk\PayoutRiskAssessor;
use App\Application\UseCases\Support\BestEffort;
use App\Domain\Booking\Booking;
use App\Domain\Booking\ClaimPolicy;
use App\Domain\Risk\PayoutGate;
use App\Domain\Rules\BusinessRules;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\Money;
use App\Domain\Shared\Result;
use App\Domain\Shared\Text;
use Psr\Log\LoggerInterface;

/**
 * Registra una transferencia manual a un aliado (RF-13). Cada reserva debe estar concluida, con 48 horas cumplidas, sin
 * reclamación abierta y sin contracargo en curso (M-04); el aliado no puede estar retenido ni bloqueado por el antifraude de la
 * CLABE (M-06: `payout_on_hold` / `payout_blocked`, con la causa en `details`). Se descuentan los cargos pendientes del aliado (comisión de pasarela por cancelar) que quepan completos en
 * el pago; el resto queda para la siguiente liquidación. Es todo o nada: si una reserva no procede, no se liquida ninguna.
 */
final readonly class RegisterPayout
{
    public function __construct(
        private UnitOfWork $uow,
        private UserDirectory $users,
        private AccountNotifier $notifier,
        private Clock $clock,
        private IdGenerator $ids,
        private LoggerInterface $logger,
        private BusinessRules $rules,
    ) {}

    /** @return Result<RegisterPayoutOutput> */
    public function execute(RegisterPayoutInput $input): Result
    {
        $admin = $input->actor->requireAdmin();
        if ($admin->isErr()) {
            return $admin;
        }
        $reference = Text::trim($input->transferReference);
        $uniqueIds = array_values(array_unique($input->bookingIds));
        if (mb_strlen($reference) < 3 || $uniqueIds === []) {
            return Result::fail(ErrorCode::ValidationFailed, 'Indica la referencia y las reservas');
        }

        $now = $this->clock->now();
        /** @var Result<RegisterPayoutOutput> $result */
        $result = $this->uow->run(function (Repositories $r) use ($input, $uniqueIds, $reference, $now): Result {
            $openClaims = $r->claims->openBookingIds($uniqueIds);
            $disputed = $r->disputes->activeBookingIds($uniqueIds);

            $gross = Money::zero();
            /** @var list<Booking> $settled */
            $settled = [];
            foreach ($uniqueIds as $bookingId) {
                $booking = $r->bookings->lockById($bookingId);
                if ($booking === null) {
                    return Result::fail(ErrorCode::NotFound, 'La reserva no existe');
                }
                if ($booking->props->allyId !== $input->allyId) {
                    return Result::fail(ErrorCode::Forbidden, 'La reserva no es de este aliado');
                }
                if (! ClaimPolicy::isPayoutDue($booking, $now, isset($openClaims[$booking->id()]), $this->rules)) {
                    return Result::fail(ErrorCode::PayoutNotDue, 'La reserva no se puede liquidar todavía', [
                        'folio' => $booking->props->folio,
                    ]);
                }
                // Un contracargo en curso retiene el pago de esa reserva (M-04).
                if (isset($disputed[$booking->id()])) {
                    return Result::fail(ErrorCode::PayoutOnHold, 'La reserva tiene un contracargo en curso', [
                        'reason' => 'dispute',
                        'folio' => $booking->props->folio,
                    ]);
                }
                $next = $booking->markSettled($now);
                if ($next->isErr()) {
                    return $next;
                }
                $gross = $gross->add($booking->props->allyPayout);
                $settled[] = $next->value();
            }

            // Antifraude de la CLABE (M-06): cambio reciente, demasiados cambios o CLABE en la lista de bloqueo.
            $gate = PayoutGate::check(PayoutRiskAssessor::assess($r, $input->allyId, $now));
            if ($gate->isErr()) {
                return $gate;
            }

            // Cargos pendientes del aliado, de los más antiguos a los más nuevos, mientras quepan completos.
            $remaining = $gross;
            $deductions = Money::zero();
            $chargeIds = [];
            foreach ($r->refunds->unsettledAllyCharges($input->allyId) as $charge) {
                if ($charge->amount->compare($remaining) < 0) {
                    $remaining = $remaining->subtract($charge->amount);
                    $deductions = $deductions->add($charge->amount);
                    $chargeIds[] = $charge->refundId;
                }
            }
            if (! $remaining->isPositive()) {
                return Result::fail(ErrorCode::PayoutNotDue, 'El monto a liquidar es cero');
            }

            $payoutId = $this->ids->uuid();
            $r->payouts->create(new NewPayout(
                id: $payoutId,
                allyId: $input->allyId,
                amount: $remaining,
                paidAt: $input->paidAt ?? $now,
                transferReference: $reference,
                registeredBy: $input->actor->userId,
                bookingIds: $uniqueIds,
            ));
            $r->refunds->markAllyChargesSettled($chargeIds, $payoutId);
            foreach ($settled as $booking) {
                $r->bookings->update($booking);
            }
            $r->audit->record(new AuditEntry(
                actorId: $input->actor->userId,
                action: 'payout.register',
                entity: 'ally',
                entityId: $input->allyId,
                detail: [
                    'payoutId' => $payoutId,
                    'bookings' => count($uniqueIds),
                    'grossCents' => $gross->cents,
                    'deductionsCents' => $deductions->cents,
                    'reference' => $reference,
                ],
            ));

            return Result::ok(new RegisterPayoutOutput($payoutId, $gross, $deductions, $remaining));
        });
        if ($result->isErr()) {
            return $result;
        }

        $output = $result->value();
        BestEffort::run($this->logger, 'payoutRegistered', function () use ($input, $output, $reference, $uniqueIds): void {
            $ally = $this->uow->run(static fn (Repositories $r) => $r->allies->findById($input->allyId));
            $user = $ally === null ? null : $this->users->findById($ally->userId);
            if ($user !== null) {
                $this->notifier->payoutRegistered(
                    new Recipient($user->fullName, $user->email, $user->locale),
                    $output->net,
                    $reference,
                    count($uniqueIds),
                );
            }
        });

        return $result;
    }
}
