<?php

declare(strict_types=1);

namespace App\Http\Requests\Bookings;

use App\Domain\Booking\CheckInStep;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** `POST /bookings/{folio}/check-in`: `{ step: "attendance" | "on_the_way" | "started" | "finished" }` (A-04). */
final class CheckInRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string|ValidationRule|\Stringable>> */
    public function rules(): array
    {
        return [
            'step' => ['required', 'string', Rule::enum(CheckInStep::class)],
        ];
    }

    public function step(): CheckInStep
    {
        return CheckInStep::from((string) $this->validated('step'));
    }
}
