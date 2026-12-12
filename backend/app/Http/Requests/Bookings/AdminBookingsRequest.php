<?php

declare(strict_types=1);

namespace App\Http\Requests\Bookings;

use App\Domain\Booking\BookingStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** `GET /admin/bookings?limit=&status=`: las reservas más recientes, opcionalmente de un estado. */
final class AdminBookingsRequest extends FormRequest
{
    /** Cuántas se devuelven si no se pide un límite (lo que mostraba el panel del TS). */
    public const DEFAULT_LIMIT = 100;

    /** Mayor límite aceptado (el front pide hasta 500 para encontrar el folio de una reserva). */
    public const MAX_LIMIT = 500;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string|ValidationRule|\Stringable>> */
    public function rules(): array
    {
        return [
            'limit' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_LIMIT],
            'status' => ['nullable', 'string', Rule::enum(BookingStatus::class)],
        ];
    }

    public function limit(): int
    {
        $limit = $this->validated('limit');

        return $limit === null ? self::DEFAULT_LIMIT : (int) $limit;
    }

    public function status(): ?BookingStatus
    {
        $status = $this->validated('status');

        return is_string($status) ? BookingStatus::from($status) : null;
    }
}
