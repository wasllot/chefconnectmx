<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Application\Actor;
use App\Application\UseCases\Claims\ResolveClaimInput;
use App\Domain\Booking\ClaimOutcome;
use App\Domain\Shared\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * `POST /admin/claims/{id}/resolve`: `{ resolution, outcome?, amount?, allyCharge? }` (M-03). `outcome` = `partial_refund`,
 * `full_refund`, `credit` o `no_change` (por omisión); `amount` y `allyCharge` en centavos enteros. Los topes los valida el caso de
 * uso (`claim_resolution_invalid`).
 */
final class ResolveClaimRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'resolution' => ['nullable', 'string', 'max:2000'],
            'outcome' => ['nullable', 'string', Rule::enum(ClaimOutcome::class)],
            'amount' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'allyCharge' => ['nullable', 'integer', 'min:0', 'max:100000000'],
        ];
    }

    public function toInput(Actor $actor, string $claimId): ResolveClaimInput
    {
        $outcome = $this->validated('outcome');
        $amount = $this->validated('amount');
        $allyCharge = $this->validated('allyCharge');

        return new ResolveClaimInput(
            claimId: $claimId,
            actor: $actor,
            resolution: (string) $this->validated('resolution'),
            outcome: is_string($outcome) ? ClaimOutcome::from($outcome) : ClaimOutcome::NoChange,
            amount: $amount === null ? null : Money::fromCents((int) $amount),
            allyCharge: $allyCharge === null ? null : Money::fromCents((int) $allyCharge),
        );
    }
}
