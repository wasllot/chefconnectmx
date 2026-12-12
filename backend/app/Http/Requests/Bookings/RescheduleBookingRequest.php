<?php

declare(strict_types=1);

namespace App\Http\Requests\Bookings;

use DateTimeImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/** `POST /bookings/{folio}/reschedule`: `{ newStartsAt }` (ISO‑8601 con zona). */
final class RescheduleBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string|ValidationRule|\Stringable>> */
    public function rules(): array
    {
        return [
            'newStartsAt' => IsoInstant::rules(),
        ];
    }

    public function newStartsAt(): DateTimeImmutable
    {
        return IsoInstant::parse((string) $this->validated('newStartsAt'));
    }
}
