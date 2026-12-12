<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\Application\UseCases\Identity\RequestPasswordResetInput;
use App\Domain\Shared\Locale;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** `POST /auth/password/forgot`: `{ email, locale }`. */
final class ForgotPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string|ValidationRule|\Stringable>> */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:254'],
            'locale' => ['required', 'string', Rule::enum(Locale::class)],
        ];
    }

    public function toInput(): RequestPasswordResetInput
    {
        return new RequestPasswordResetInput(
            email: (string) $this->validated('email'),
            locale: Locale::from((string) $this->validated('locale')),
        );
    }
}
