<?php

declare(strict_types=1);

namespace App\Domain\Review;

use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingStatus;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\Numbers;
use App\Domain\Shared\Result;
use App\Domain\Shared\Text;

/** Reseñas (RF-14), equivale a `review/review.ts`. Funciones puras. */
final class ReviewPolicy
{
    /**
     * Una calificación válida es un entero de 1 a 5.
     *
     * @return Result<int>
     */
    public static function parseRating(int|float $value): Result
    {
        $rating = Numbers::integerOrNull($value);

        return $rating !== null && $rating >= 1 && $rating <= 5
            ? Result::ok($rating)
            : Result::fail(ErrorCode::InvalidRating, 'La calificación debe ser de 1 a 5');
    }

    /**
     * Solo el comensal de una reserva concluida (`completed` o `settled`) puede reseñar, una sola vez (RF-14).
     *
     * @return Result<null>
     */
    public static function canReview(Booking $booking, string $reviewerId, bool $alreadyReviewed): Result
    {
        $concluded = $booking->status() === BookingStatus::Completed || $booking->status() === BookingStatus::Settled;

        return $concluded && $booking->props->dinerId === $reviewerId && ! $alreadyReviewed
            ? Result::ok()
            : Result::fail(ErrorCode::ReviewNotAllowed, 'No es posible reseñar esta reserva');
    }

    /** Nombre público de la reseña: nombre de pila e inicial del apellido ("María G."). */
    public static function publicReviewerName(string $fullName): string
    {
        $parts = Text::words($fullName);
        if ($parts === []) {
            return '—';
        }

        $first = $parts[0];
        $rest = array_slice($parts, 1);
        if ($rest === []) {
            return $first;
        }

        $lastInitial = mb_strtoupper(mb_substr($rest[count($rest) - 1], 0, 1));

        return $lastInitial === '' ? $first : "{$first} {$lastInitial}.";
    }
}
