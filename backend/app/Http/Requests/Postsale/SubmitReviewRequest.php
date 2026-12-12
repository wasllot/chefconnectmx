<?php

declare(strict_types=1);

namespace App\Http\Requests\Postsale;

use App\Application\Actor;
use App\Application\UseCases\Reviews\SubmitReviewInput;
use Illuminate\Foundation\Http\FormRequest;

/**
 * `POST /bookings/{folio}/review`: `{ rating, comment }`. La calificación llega como número; que sea un entero de 1 a 5 lo decide
 * el caso de uso (`invalid_rating`).
 */
final class SubmitReviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'rating' => ['required', 'numeric', 'min:-1000', 'max:1000'],
            'comment' => ['nullable', 'string', 'max:5000'],
        ];
    }

    public function toInput(Actor $actor, string $bookingId): SubmitReviewInput
    {
        $comment = $this->validated('comment');

        return new SubmitReviewInput(
            bookingId: $bookingId,
            actor: $actor,
            rating: self::number($this->validated('rating')),
            comment: is_string($comment) ? $comment : null,
        );
    }

    /** Número tal cual llegó: entero si no tiene parte decimal (4 y 4.0 son 4; 4.5 se queda en 4.5). */
    private static function number(mixed $value): int|float
    {
        if (is_int($value)) {
            return $value;
        }
        $number = (float) $value;

        return floor($number) === $number ? (int) $number : $number;
    }
}
