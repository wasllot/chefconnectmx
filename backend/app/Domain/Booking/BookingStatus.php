<?php

declare(strict_types=1);

namespace App\Domain\Booking;

/**
 * Estados de una reserva. `transitions()` es la única fuente de verdad del ciclo de vida
 * (equivale a `BOOKING_TRANSITIONS` del TS).
 */
enum BookingStatus: string
{
    /** Solicitada, sin pago. */
    case Requested = 'requested';
    /** Aceptada por el aliado; fecha apartada, en espera de pago. */
    case Accepted = 'accepted';
    /** Pagada y confirmada. */
    case Confirmed = 'confirmed';
    /** Servicio concluido. */
    case Completed = 'completed';
    /** Liquidada al aliado. */
    case Settled = 'settled';
    case Rejected = 'rejected';
    case Expired = 'expired';
    case Cancelled = 'cancelled';
    case Refunded = 'refunded';

    /**
     * Estados a los que se puede pasar desde este.
     *
     * @return list<self>
     */
    public function transitions(): array
    {
        return match ($this) {
            self::Requested => [self::Accepted, self::Rejected, self::Expired, self::Cancelled],
            self::Accepted => [self::Confirmed, self::Expired, self::Cancelled],
            self::Confirmed => [self::Completed, self::Cancelled],
            self::Completed => [self::Settled],
            self::Cancelled => [self::Refunded],
            self::Settled, self::Rejected, self::Expired, self::Refunded => [],
        };
    }

    public function canTransitionTo(self $next): bool
    {
        return in_array($next, $this->transitions(), true);
    }

    /**
     * Estados en los que la fecha está apartada para el aliado (bloquea su agenda):
     * `accepted`, `confirmed`, `completed` y `settled` (`SLOT_HOLDING_STATUSES` del TS).
     *
     * @return list<self>
     */
    public static function slotHolding(): array
    {
        return [self::Accepted, self::Confirmed, self::Completed, self::Settled];
    }

    public function holdsSlot(): bool
    {
        return in_array($this, self::slotHolding(), true);
    }
}
