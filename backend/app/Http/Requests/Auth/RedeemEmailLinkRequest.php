<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\Application\UseCases\Identity\RedeemEmailLinkInput;
use Illuminate\Foundation\Http\FormRequest;

/** `POST /auth/email-link/redeem`: `{ code }`. */
final class RedeemEmailLinkRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:200'],
        ];
    }

    public function toInput(): RedeemEmailLinkInput
    {
        return new RedeemEmailLinkInput((string) $this->validated('code'));
    }
}
