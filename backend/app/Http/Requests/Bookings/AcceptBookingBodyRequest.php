<?php

declare(strict_types=1);

namespace App\Http\Requests\Bookings;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/** `POST /bookings/{folio}/accept`: `{ allergiesConfirmed?: boolean }` (P-05; por omisión `false`). */
final class AcceptBookingBodyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string|ValidationRule|\Stringable>> */
    public function rules(): array
    {
        return [
            'allergiesConfirmed' => ['sometimes', 'boolean'],
        ];
    }

    public function allergiesConfirmed(): bool
    {
        return $this->boolean('allergiesConfirmed');
    }
}
