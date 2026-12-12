<?php

declare(strict_types=1);

namespace App\Http\Requests\Studio;

use App\Application\UseCases\Studio\SetPayoutAccountInput;

/** `PUT /ally/payout-account`: `{ clabe }`. El formato y el dígito verificador los valida el dominio (`invalid_clabe`). */
final class PayoutAccountRequest extends AllyRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'clabe' => ['required', 'string', 'max:64'],
        ];
    }

    public function toInput(): SetPayoutAccountInput
    {
        return new SetPayoutAccountInput($this->actor(), self::asString($this->validated('clabe')));
    }
}
