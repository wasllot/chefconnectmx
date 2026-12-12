<?php

declare(strict_types=1);

namespace App\Application\UseCases\Panels\Ally;

use App\Application\Ports\Clock;
use App\Application\ReadModels\Panels\AllyCharge;
use App\Application\ReadModels\Panels\AllyPanelReader;
use App\Application\ReadModels\Panels\AllyPayoutRow;
use App\Application\ReadModels\Panels\DateRange;
use App\Application\ReadModels\Panels\EarningBooking;
use App\Domain\Booking\BookingStatus;
use App\Domain\Rules\BusinessRules;
use App\Domain\Shared\MexicoTime;
use App\Domain\Shared\Money;
use App\Domain\Shared\Result;
use DateTimeImmutable;

/**
 * `GET /panel/ally/earnings`: estado de cuenta del aliado por reserva pagada (total, comisión, lo que le toca, en qué va su pago y
 * la fecha estimada = fin del servicio + `payoutDelayHours`), cargos por cancelar y liquidaciones recibidas. `from`/`to`
 * (opcionales) acotan las reservas por fecha del servicio y las liquidaciones por fecha de pago.
 */
final readonly class GetAllyEarnings
{
    /** Si solo llega una de las dos fechas, el periodo abarca un año. */
    private const DEFAULT_DAYS = 365;

    public function __construct(
        private AllyPanelAccess $access,
        private AllyPanelReader $panel,
        private BusinessRules $rules,
        private Clock $clock,
    ) {}

    /** @return Result<AllyEarnings> */
    public function execute(AllyPanelInput $input): Result
    {
        $resolved = $this->access->resolve($input->actor, $input->allyId);
        if ($resolved->isErr()) {
            return $resolved;
        }
        $now = $this->clock->now();
        $range = null;
        if ($input->from !== null || $input->to !== null) {
            $period = DateRange::resolve($input->from, $input->to, $now, self::DEFAULT_DAYS);
            if ($period->isErr()) {
                return $period;
            }
            $range = $period->value();
        }
        $allyId = $resolved->value()->allyId;
        $delay = $this->rules->payoutDelayHours;

        $items = array_map(fn (EarningBooking $booking): EarningItem => $this->item($booking, $now, $delay), $this->panel->paidBookings($allyId, $range));
        $charges = $this->panel->charges($allyId);
        $payouts = $this->panel->payouts($allyId, $range);

        $gross = $commission = $allyPayout = $pending = 0;
        $next = null;
        foreach ($items as $item) {
            $gross += $item->booking->total->cents;
            $commission += $item->booking->commission->cents;
            $allyPayout += $item->booking->allyPayout->cents;
            if ($item->payoutStatus !== PayoutStatus::Paid) {
                $pending += $item->booking->allyPayout->cents;
            }
            if ($item->payoutStatus !== PayoutStatus::Paid && $item->payoutStatus !== PayoutStatus::InReview && $item->estimatedPayoutAt !== null) {
                $next = $next === null || $item->estimatedPayoutAt < $next ? $item->estimatedPayoutAt : $next;
            }
        }
        $pendingCharges = array_sum(array_map(static fn (AllyCharge $charge): int => $charge->settled ? 0 : $charge->amount->cents, $charges));
        $paid = array_sum(array_map(static fn (AllyPayoutRow $payout): int => $payout->amount->cents, $payouts));

        return Result::ok(new AllyEarnings(
            payoutDelayHours: $delay,
            summary: new EarningsSummary(
                gross: Money::fromCents($gross),
                commission: Money::fromCents($commission),
                allyPayout: Money::fromCents($allyPayout),
                pendingCharges: Money::fromCents($pendingCharges),
                paid: Money::fromCents($paid),
                pending: Money::fromCents($pending),
                nextPayoutAt: $next,
            ),
            items: $items,
            charges: $charges,
            payouts: $payouts,
        ));
    }

    private function item(EarningBooking $booking, DateTimeImmutable $now, int $delay): EarningItem
    {
        if ($booking->status === BookingStatus::Settled || $booking->payoutId !== null) {
            return new EarningItem($booking, PayoutStatus::Paid, null);
        }
        $estimated = MexicoTime::addHours($booking->endsAt, $delay);
        $status = match (true) {
            $booking->status === BookingStatus::Confirmed => PayoutStatus::Scheduled,
            $booking->hasOpenClaim => PayoutStatus::InReview,
            $estimated <= $now => PayoutStatus::Due,
            default => PayoutStatus::Waiting,
        };

        return new EarningItem($booking, $status, $estimated);
    }
}
