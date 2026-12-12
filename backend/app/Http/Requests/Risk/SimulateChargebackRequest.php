<?php

declare(strict_types=1);

namespace App\Http\Requests\Risk;

use Illuminate\Foundation\Http\FormRequest;

/** `POST /dev/checkout/{folio}/chargeback` (solo desarrollo): `{ amount?, reason? }` (por omisión, el total del pago aprobado). */
final class SimulateChargebackRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'amount' => ['nullable', 'integer', 'min:1', 'max:100000000'],
            'reason' => ['nullable', 'string', 'max:120'],
        ];
    }

    public function amount(): ?int
    {
        $amount = $this->validated('amount');

        return $amount === null ? null : (int) $amount;
    }

    public function reason(): ?string
    {
        $reason = $this->validated('reason');

        return is_string($reason) && $reason !== '' ? $reason : null;
    }
}
