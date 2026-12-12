<?php

declare(strict_types=1);

namespace App\Http\Requests\Bookings;

use App\Domain\Payment\PaymentStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/** `POST /dev/checkout/{folio}/pay` (solo desarrollo): `{ outcome: 'approved' | 'rejected' }`. */
final class SimulatePaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string|ValidationRule|\Stringable>> */
    public function rules(): array
    {
        return [
            'outcome' => ['required', 'string', 'in:approved,rejected'],
        ];
    }

    /** El estado con el que la pasarela simulada reportará el pago. */
    public function status(): PaymentStatus
    {
        return $this->validated('outcome') === 'approved' ? PaymentStatus::Approved : PaymentStatus::Rejected;
    }
}
