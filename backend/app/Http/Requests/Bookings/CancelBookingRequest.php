<?php

declare(strict_types=1);

namespace App\Http\Requests\Bookings;

use App\Domain\Booking\CancellationReason;
use App\Domain\Booking\CancelledBy;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * `POST /bookings/{folio}/cancel`: `{ reason: 'standard' | 'force_majeure', onBehalfOf?: 'diner' | 'ally' }`. Quién puede
 * cancelar, quién puede declarar fuerza mayor y si `onBehalfOf` es obligatorio (administrador) lo decide `CancelBooking`.
 */
final class CancelBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string|ValidationRule|\Stringable>> */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', Rule::enum(CancellationReason::class)],
            'onBehalfOf' => ['nullable', 'string', Rule::enum(CancelledBy::class)],
        ];
    }

    public function reason(): CancellationReason
    {
        return CancellationReason::from((string) $this->validated('reason'));
    }

    public function onBehalfOf(): ?CancelledBy
    {
        $party = $this->validated('onBehalfOf');

        return is_string($party) ? CancelledBy::from($party) : null;
    }
}
