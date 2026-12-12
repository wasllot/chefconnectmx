<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Application\Actor;
use App\Application\UseCases\Money\CreateManualRefundInput;
use App\Domain\Shared\Money;
use Illuminate\Foundation\Http\FormRequest;

/**
 * `POST /admin/refunds`: `{ bookingId, paymentId, amount, reason }` con `amount` en centavos enteros. Que el monto sea positivo y
 * el motivo suficiente lo decide el caso de uso (`validation_failed`).
 */
final class CreateManualRefundRequest extends FormRequest
{
    /** Tope técnico del monto (mil millones de pesos): el caso de uso nunca deja devolver más de lo pagado. */
    private const MAX_CENTS = 100_000_000_000;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'bookingId' => ['required', 'string', 'max:64'],
            'paymentId' => ['required', 'string', 'max:64'],
            'amount' => ['required', 'integer', 'min:-'.self::MAX_CENTS, 'max:'.self::MAX_CENTS],
            'reason' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function toInput(Actor $actor): CreateManualRefundInput
    {
        return new CreateManualRefundInput(
            bookingId: (string) $this->validated('bookingId'),
            paymentId: (string) $this->validated('paymentId'),
            amount: Money::fromCents((int) $this->validated('amount')),
            reason: (string) $this->validated('reason'),
            actor: $actor,
        );
    }
}
