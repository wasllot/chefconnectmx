<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Application\Actor;
use App\Application\UseCases\Money\RegisterPayoutInput;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Foundation\Http\FormRequest;

/**
 * `POST /admin/payouts`: `{ allyId, bookingIds, transferReference, paidAt? }` (`paidAt` en ISO‑8601; por omisión, ahora). Una lista
 * vacía o una referencia corta las rechaza el caso de uso (`validation_failed`).
 */
final class RegisterPayoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'allyId' => ['required', 'string', 'max:64'],
            'bookingIds' => ['present', 'array', 'max:500'],
            'bookingIds.*' => ['required', 'string', 'max:64'],
            'transferReference' => ['nullable', 'string', 'max:200'],
            'paidAt' => ['nullable', 'string', 'date'],
        ];
    }

    public function toInput(Actor $actor): RegisterPayoutInput
    {
        /** @var list<string> $bookingIds */
        $bookingIds = array_values(array_map('strval', (array) $this->validated('bookingIds')));
        $paidAt = $this->validated('paidAt');

        return new RegisterPayoutInput(
            allyId: (string) $this->validated('allyId'),
            bookingIds: $bookingIds,
            transferReference: (string) $this->validated('transferReference'),
            actor: $actor,
            paidAt: is_string($paidAt) ? (new DateTimeImmutable($paidAt))->setTimezone(new DateTimeZone('UTC')) : null,
        );
    }
}
