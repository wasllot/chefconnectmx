<?php

declare(strict_types=1);

namespace App\Application\UseCases\Panels;

use App\Application\ReadModels\Panels\CohortBooking;
use App\Domain\Booking\BookingStatus;
use App\Domain\Shared\MexicoTime;

/**
 * Embudo y tasas de una cohorte de reservas (las creadas en un periodo). Cálculo puro, compartido por el tablero del
 * administrador y las estadísticas del aliado:
 *
 * - tasa de aceptación = aceptadas ÷ (aceptadas + rechazadas + vencidas sin aceptar); `null` si el divisor es 0;
 * - tiempo de respuesta = media de `accepted_at − created_at` (aceptadas) y `updated_at − created_at` (rechazadas), en minutos;
 * - motivos de rechazo: el código antes de `:` del motivo (`"unavailable: …"`), `other` si no lo trae o no se reconoce.
 */
final readonly class CohortMetrics
{
    /** Códigos de motivo de rechazo que manda el panel del aliado (acuerdo 1 de docs/API-PANELS.md). */
    public const REJECTION_REASONS = ['unavailable', 'location', 'guests', 'menu', 'lead_time', 'other'];

    /**
     * @param  array<string, int>  $rejectionReasons  Código → cuántas, de mayor a menor.
     */
    public function __construct(
        public int $requests,
        public int $accepted,
        public int $paid,
        public int $completed,
        public int $rejected,
        public int $expired,
        public int $cancelledByAlly,
        public int $cancelledByDiner,
        public ?float $acceptanceRate,
        public ?float $avgResponseMinutes,
        public array $rejectionReasons,
    ) {}

    /** @param  list<CohortBooking>  $bookings */
    public static function of(array $bookings): self
    {
        $accepted = $paid = $completed = $rejected = $expired = $expiredUnaccepted = $byAlly = $byDiner = 0;
        $responseMinutes = [];
        $reasons = [];

        foreach ($bookings as $booking) {
            if ($booking->acceptedAt !== null) {
                $accepted++;
                $responseMinutes[] = MexicoTime::hoursBetween($booking->createdAt, $booking->acceptedAt) * 60;
            }
            if ($booking->paidAt !== null) {
                $paid++;
            }
            if ($booking->completedAt !== null) {
                $completed++;
            }
            if ($booking->status === BookingStatus::Rejected) {
                $rejected++;
                $responseMinutes[] = MexicoTime::hoursBetween($booking->createdAt, $booking->updatedAt) * 60;
                $code = self::reasonCode($booking->rejectionReason);
                $reasons[$code] = ($reasons[$code] ?? 0) + 1;
            }
            if ($booking->status === BookingStatus::Expired) {
                $expired++;
                if ($booking->acceptedAt === null) {
                    $expiredUnaccepted++;
                }
            }
            if ($booking->cancelledBy === 'ally') {
                $byAlly++;
            } elseif ($booking->cancelledBy === 'diner') {
                $byDiner++;
            }
        }
        arsort($reasons);

        return new self(
            requests: count($bookings),
            accepted: $accepted,
            paid: $paid,
            completed: $completed,
            rejected: $rejected,
            expired: $expired,
            cancelledByAlly: $byAlly,
            cancelledByDiner: $byDiner,
            acceptanceRate: self::ratio($accepted, $accepted + $rejected + $expiredUnaccepted),
            avgResponseMinutes: $responseMinutes === [] ? null : round(array_sum($responseMinutes) / count($responseMinutes), 1),
            rejectionReasons: $reasons,
        );
    }

    /** Proporción con 4 decimales; `null` si no hay base. */
    public static function ratio(int $part, int $whole): ?float
    {
        return $whole === 0 ? null : round($part / $whole, 4);
    }

    /** Código del motivo de rechazo (`"unavailable: tengo otro evento"` → `unavailable`). */
    public static function reasonCode(?string $reason): string
    {
        if ($reason !== null && preg_match('/^\s*([a-z_]+)\s*:/', $reason, $match) === 1 && in_array($match[1], self::REJECTION_REASONS, true)) {
            return $match[1];
        }

        return 'other';
    }
}
