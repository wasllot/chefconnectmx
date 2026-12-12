<?php

declare(strict_types=1);

namespace App\Domain\Booking;

use App\Domain\Rules\BusinessRules;
use App\Domain\Shared\Err;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\MexicoTime;
use App\Domain\Shared\Result;
use DateTimeImmutable;

/**
 * Agregado de reserva. Inmutable: cada transición devuelve una instancia nueva (o un error de dominio) y nunca
 * modifica la actual. El ciclo de vida lo fija `BookingStatus::transitions()`.
 *
 * Se crea con `request()` (solicitud nueva) o se rehidrata desde lo persistido con `rehydrate()`; todas sus
 * propiedades se leen en `$booking->props` (`BookingProps`, con `toArray()`).
 */
final readonly class Booking
{
    private function __construct(public BookingProps $props) {}

    public static function rehydrate(BookingProps $props): self
    {
        return new self($props);
    }

    /**
     * Crea una solicitud de reserva (todavía sin pago). Valida las invariantes propias del agregado:
     * anticipación mínima, consentimiento de datos de salud y cotización consistente.
     *
     * @return Result<Booking>
     */
    public static function request(RequestBookingInput $input, BusinessRules $rules): Result
    {
        $lead = Deadlines::validateLeadTime($input->now, $input->startsAt, $rules);
        if ($lead->isErr()) {
            return $lead;
        }

        if ($input->quote->guests < 1) {
            return Result::fail(ErrorCode::GuestsOutOfRange);
        }
        $allergies = Allergies::declare($input->allergens, $input->allergySeverity, $input->dietaryRestrictions);
        if ($allergies->isErr()) {
            return $allergies;
        }
        // Declarar alérgenos ES declarar una restricción de salud: exige el mismo consentimiento expreso (RF-08).
        $hasHealthRestrictions = $input->hasHealthRestrictions || ! $allergies->value()->isEmpty();
        if ($hasHealthRestrictions && $input->sensitiveDataConsentAt === null) {
            return Result::fail(
                ErrorCode::HealthConsentRequired,
                'Se requiere consentimiento expreso para datos de salud',
            );
        }
        if (! $input->quote->total->equals($input->quote->pricePerPerson->times($input->quote->guests))) {
            return Result::fail(ErrorCode::InvariantViolation, 'La cotización no es consistente');
        }

        return Result::ok(new self(new BookingProps(
            id: $input->id,
            folio: $input->folio,
            dinerId: $input->dinerId,
            allyId: $input->allyId,
            packageId: $input->packageId,
            zoneId: $input->zoneId,
            startsAt: $input->startsAt,
            endsAt: MexicoTime::addMinutes($input->startsAt, $input->durationMinutes),
            address: $input->address,
            guests: $input->quote->guests,
            selections: $input->selections,
            dietaryRestrictions: $input->dietaryRestrictions,
            hasHealthRestrictions: $hasHealthRestrictions,
            sensitiveDataConsentAt: $input->sensitiveDataConsentAt,
            notes: $input->notes,
            invoice: $input->invoice,
            termsVersion: $input->termsVersion,
            termsAcceptedAt: $input->now,
            pricePerPerson: $input->quote->pricePerPerson,
            total: $input->quote->total,
            commission: $input->quote->commission,
            allyPayout: $input->quote->allyPayout,
            status: BookingStatus::Requested,
            acceptanceDeadline: Deadlines::acceptanceDeadline($input->now, $input->startsAt, $rules),
            paymentDeadline: null,
            nonRefundable: false,
            checkoutUrl: null,
            rejectionReason: null,
            cancelledAt: null,
            cancelledBy: null,
            cancellation: null,
            rescheduleUntil: null,
            reminderSentAt: null,
            acceptedAt: null,
            paidAt: null,
            completedAt: null,
            settledAt: null,
            createdAt: $input->now,
            updatedAt: $input->now,
            version: 0,
            allergens: $allergies->value()->allergens,
            allergySeverity: $allergies->value()->severity,
        )));
    }

    // ---- Consultas -------------------------------------------------------------------------

    public function id(): string
    {
        return $this->props->id;
    }

    public function status(): BookingStatus
    {
        return $this->props->status;
    }

    /** ¿La fecha está apartada para el aliado (bloquea su agenda)? */
    public function isHoldingSlot(): bool
    {
        return $this->props->status->holdsSlot();
    }

    public function canTransitionTo(BookingStatus $next): bool
    {
        return $this->props->status->canTransitionTo($next);
    }

    /** Alergias declaradas por el comensal (P-05). */
    public function allergies(): Allergies
    {
        return Allergies::rehydrate($this->props->allergens, $this->props->allergySeverity);
    }

    public function hasAllergies(): bool
    {
        return $this->props->allergens !== [];
    }

    /** ¿Venció el plazo vigente (aceptación o pago) sin respuesta? */
    public function isOverdue(DateTimeImmutable $now): bool
    {
        return match ($this->props->status) {
            BookingStatus::Requested => $now > $this->props->acceptanceDeadline,
            BookingStatus::Accepted => $this->props->paymentDeadline !== null && $now > $this->props->paymentDeadline,
            default => false,
        };
    }

    // ---- Transiciones ----------------------------------------------------------------------

    /**
     * El aliado acepta: la fecha queda apartada y comienza el plazo de pago. Si la solicitud trae alergias, el aliado debe
     * confirmar expresamente que puede atenderlas (P-05); la confirmación queda registrada con la hora de aceptación.
     *
     * @return Result<Booking>
     */
    public function accept(DateTimeImmutable $now, string $checkoutUrl, BusinessRules $rules, bool $allergiesConfirmed = false): Result
    {
        if ($this->status() !== BookingStatus::Requested) {
            return self::invalidTransition($this->status(), BookingStatus::Accepted);
        }
        if ($now > $this->props->acceptanceDeadline) {
            return Result::fail(ErrorCode::ResponseDeadlinePassed, 'El plazo para aceptar ya venció');
        }
        $allergyCheck = $this->requireAllergiesConfirmed($allergiesConfirmed);
        if ($allergyCheck->isErr()) {
            return $allergyCheck;
        }

        return Result::ok($this->next($now, [
            'status' => BookingStatus::Accepted,
            'acceptedAt' => $now,
            'paymentDeadline' => Deadlines::paymentDeadline($now, $this->props->startsAt, $rules),
            'nonRefundable' => Deadlines::isNonRefundable($now, $this->props->startsAt, $rules),
            'checkoutUrl' => $checkoutUrl,
            'allergiesConfirmedAt' => $this->hasAllergies() ? $now : null,
        ]));
    }

    /**
     * ¿Puede aceptarse respecto de las alergias? Con alergias, solo si el aliado las confirmó expresamente.
     *
     * @return Result<null>
     */
    public function requireAllergiesConfirmed(bool $allergiesConfirmed): Result
    {
        if ($this->hasAllergies() && ! $allergiesConfirmed) {
            return Result::fail(
                ErrorCode::AllergiesNotConfirmed,
                'Confirma que puedes atender las alergias de la solicitud',
                ['allergens' => $this->allergies()->codes(), 'allergySeverity' => $this->props->allergySeverity->value],
            );
        }

        return Result::ok(null);
    }

    /**
     * Check-in del aliado (A-04): confirmar asistencia, «Voy en camino», «Inicié» y «Terminé». Idempotente (un paso ya marcado
     * conserva su hora), en orden y solo cerca de la hora del evento (ventana de `OperationsRules`). Marcar «Voy en camino»
     * confirma también la asistencia si faltaba.
     *
     * @return Result<Booking>
     */
    public function checkIn(CheckInStep $step, DateTimeImmutable $now, BusinessRules $rules): Result
    {
        $p = $this->props;
        $allowed = $step === CheckInStep::Attendance
            ? [BookingStatus::Confirmed]
            : [BookingStatus::Confirmed, BookingStatus::Completed];
        if (! in_array($p->status, $allowed, true)) {
            return Result::fail(ErrorCode::InvalidTransition, 'El check-in solo aplica a reservas pagadas y vigentes', [
                'status' => $p->status->value,
                'step' => $step->value,
            ]);
        }
        if ($this->checkInAt($step) !== null) {
            return Result::ok($this);
        }

        $required = $step->requires();
        if ($required !== null && $this->checkInAt($required) === null) {
            return Result::fail(ErrorCode::CheckInOutOfOrder, 'Falta marcar el paso anterior', ['step' => $step->value, 'requires' => $required->value]);
        }
        if ($step === CheckInStep::Attendance && $p->onTheWayAt !== null) {
            return Result::fail(ErrorCode::CheckInOutOfOrder, 'La asistencia se confirma antes de salir', ['step' => $step->value]);
        }
        if ($step !== CheckInStep::Attendance && $p->finishedAt !== null) {
            return Result::fail(ErrorCode::CheckInOutOfOrder, 'El servicio ya se marcó como terminado', ['step' => $step->value]);
        }

        $window = $rules->operations;
        $opensAt = MexicoTime::addMinutes($p->startsAt, -$window->checkInOpensMinutesBefore);
        $closesAt = MexicoTime::addMinutes($p->endsAt, $window->checkInClosesMinutesAfter);
        $open = $step === CheckInStep::Attendance
            ? $now < $p->endsAt
            : $now >= $opensAt && $now <= $closesAt;
        if (! $open) {
            return Result::fail(ErrorCode::CheckInWindowClosed, 'Ese paso solo se puede marcar cerca de la hora del evento', [
                'step' => $step->value,
                'opensAt' => $opensAt->format('Y-m-d\TH:i:s.v\Z'),
                'closesAt' => $closesAt->format('Y-m-d\TH:i:s.v\Z'),
            ]);
        }

        $patch = [$step->property() => $now];
        if ($step === CheckInStep::OnTheWay && $p->attendanceConfirmedAt === null) {
            $patch['attendanceConfirmedAt'] = $now;
        }

        return Result::ok($this->next($now, $patch));
    }

    /** Hora en que se marcó un paso del check-in (null si no se ha marcado). */
    public function checkInAt(CheckInStep $step): ?DateTimeImmutable
    {
        return match ($step) {
            CheckInStep::Attendance => $this->props->attendanceConfirmedAt,
            CheckInStep::OnTheWay => $this->props->onTheWayAt,
            CheckInStep::Started => $this->props->startedAt,
            CheckInStep::Finished => $this->props->finishedAt,
        };
    }

    /**
     * El aliado rechaza la solicitud: se libera sin cobro.
     *
     * @return Result<Booking>
     */
    public function reject(DateTimeImmutable $now, ?string $reason = null): Result
    {
        if ($this->status() !== BookingStatus::Requested) {
            return self::invalidTransition($this->status(), BookingStatus::Rejected);
        }

        return Result::ok($this->next($now, ['status' => BookingStatus::Rejected, 'rejectionReason' => $reason]));
    }

    /**
     * Cierra sin cobro una solicitud cuyo plazo (de aceptación o de pago) venció.
     *
     * @return Result<Booking>
     */
    public function expire(DateTimeImmutable $now): Result
    {
        if ($this->status() !== BookingStatus::Requested && $this->status() !== BookingStatus::Accepted) {
            return self::invalidTransition($this->status(), BookingStatus::Expired);
        }
        if (! $this->isOverdue($now)) {
            return Result::fail(ErrorCode::InvalidTransition, 'El plazo aún no vence');
        }

        return Result::ok($this->next($now, ['status' => BookingStatus::Expired, 'checkoutUrl' => null]));
    }

    /**
     * Mercado Pago confirmó el pago: la reserva queda pagada y confirmada.
     *
     * @return Result<Booking>
     */
    public function confirmPayment(DateTimeImmutable $now): Result
    {
        if ($this->status() !== BookingStatus::Accepted) {
            return self::invalidTransition($this->status(), BookingStatus::Confirmed);
        }

        return Result::ok($this->next($now, ['status' => BookingStatus::Confirmed, 'paidAt' => $now, 'checkoutUrl' => null]));
    }

    /**
     * Cancela la reserva. Antes del pago no hay dinero que mover; después, la política (RF-11)
     * calcula reembolso, pago al aliado y quién absorbe la comisión de la pasarela.
     * Por fuerza mayor la reserva no se cancela: se concede una reprogramación sin costo.
     *
     * @return Result<CancelResult>
     */
    public function cancel(CancelBookingInput $input, BusinessRules $rules): Result
    {
        if (! $this->canTransitionTo(BookingStatus::Cancelled)) {
            return self::invalidTransition($this->status(), BookingStatus::Cancelled);
        }

        $outcome = CancellationPolicy::evaluate(
            new CancellationInput(
                party: $input->party,
                reason: $input->reason,
                paid: $this->status() === BookingStatus::Confirmed,
                total: $this->props->total,
                gatewayFee: $input->gatewayFee,
                startsAt: $this->props->startsAt,
                cancelledAt: $input->now,
            ),
            $rules,
        );

        if ($outcome instanceof RescheduleOutcome) {
            return Result::ok(new CancelResult(
                $this->next($input->now, ['rescheduleUntil' => $outcome->rescheduleUntil]),
                $outcome,
            ));
        }

        return Result::ok(new CancelResult(
            $this->next($input->now, [
                'status' => BookingStatus::Cancelled,
                'cancelledAt' => $input->now,
                'cancelledBy' => $input->party,
                'cancellation' => $outcome instanceof RefundOutcome ? $outcome : null,
                'checkoutUrl' => null,
            ]),
            $outcome,
        ));
    }

    /**
     * Reprograma una reserva con fuerza mayor dentro de la ventana concedida.
     *
     * @return Result<Booking>
     */
    public function reschedule(RescheduleInput $input, BusinessRules $rules): Result
    {
        $rescheduleUntil = $this->props->rescheduleUntil;
        if ($this->status() !== BookingStatus::Confirmed || $rescheduleUntil === null || $input->now > $rescheduleUntil) {
            return Result::fail(ErrorCode::InvalidTransition, 'La reserva no admite reprogramación');
        }
        if ($input->newStartsAt > $rescheduleUntil) {
            return Result::fail(ErrorCode::LeadTimeTooShort, 'La nueva fecha excede el plazo de reprogramación');
        }
        $lead = Deadlines::validateLeadTime($input->now, $input->newStartsAt, $rules);
        if ($lead->isErr()) {
            return $lead;
        }

        return Result::ok($this->next($input->now, [
            'startsAt' => $input->newStartsAt,
            'endsAt' => MexicoTime::addMinutes($input->newStartsAt, $input->durationMinutes),
            'rescheduleUntil' => null,
            'reminderSentAt' => null,
            // Nueva fecha: el aliado vuelve a confirmar su asistencia (los recordatorios corren de nuevo por fecha de inicio).
            'attendanceConfirmedAt' => null,
        ]));
    }

    /**
     * Marca el servicio como concluido (solo después de la hora de término).
     *
     * @return Result<Booking>
     */
    public function complete(DateTimeImmutable $now): Result
    {
        if ($this->status() !== BookingStatus::Confirmed) {
            return self::invalidTransition($this->status(), BookingStatus::Completed);
        }
        if ($now < $this->props->endsAt) {
            return Result::fail(ErrorCode::InvalidTransition, 'El servicio aún no termina');
        }

        return Result::ok($this->next($now, ['status' => BookingStatus::Completed, 'completedAt' => $now]));
    }

    /**
     * Se liquidó al aliado (solo una reserva concluida).
     *
     * @return Result<Booking>
     */
    public function markSettled(DateTimeImmutable $now): Result
    {
        if ($this->status() !== BookingStatus::Completed) {
            return self::invalidTransition($this->status(), BookingStatus::Settled);
        }

        return Result::ok($this->next($now, ['status' => BookingStatus::Settled, 'settledAt' => $now]));
    }

    /**
     * El administrador ejecutó el reembolso en Mercado Pago.
     *
     * @return Result<Booking>
     */
    public function markRefunded(DateTimeImmutable $now): Result
    {
        if ($this->status() !== BookingStatus::Cancelled || $this->props->cancellation === null) {
            return Result::fail(ErrorCode::RefundNotApplicable, 'La reserva no tiene un reembolso pendiente');
        }

        return Result::ok($this->next($now, ['status' => BookingStatus::Refunded]));
    }

    public function markReminderSent(DateTimeImmutable $now): self
    {
        return $this->next($now, ['reminderSentAt' => $now]);
    }

    /** Horas que faltan para el servicio (negativo si ya empezó). */
    public function hoursUntilService(DateTimeImmutable $now): float
    {
        return MexicoTime::hoursBetween($now, $this->props->startsAt);
    }

    private static function invalidTransition(BookingStatus $from, BookingStatus $to): Err
    {
        return Result::fail(
            ErrorCode::InvalidTransition,
            "No se puede pasar de {$from->value} a {$to->value}",
            ['from' => $from->value, 'to' => $to->value],
        );
    }

    /**
     * @param  array<string, mixed>  $patch
     */
    private function next(DateTimeImmutable $now, array $patch): self
    {
        return new self($this->props->with([...$patch, 'updatedAt' => $now]));
    }
}
