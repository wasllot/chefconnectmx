<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\Application\UseCases\Identity\RegisterAccountInput;
use App\Domain\Shared\Locale;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * `POST /auth/register`: `{ fullName, email, phone, password, locale }` (mismos límites que `registerSchema` del TS). La
 * contraseña corta no es un error de forma sino `weak_password`, que decide el caso de uso.
 */
final class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string|ValidationRule|\Stringable>> */
    public function rules(): array
    {
        return [
            'fullName' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:254'],
            'phone' => ['required', 'string', 'min:7', 'max:25'],
            'password' => ['required', 'string', 'max:200'],
            'locale' => ['required', 'string', Rule::enum(Locale::class)],
        ];
    }

    public function toInput(): RegisterAccountInput
    {
        return new RegisterAccountInput(
            fullName: (string) $this->validated('fullName'),
            email: (string) $this->validated('email'),
            phone: (string) $this->validated('phone'),
            password: (string) $this->validated('password'),
            locale: Locale::from((string) $this->validated('locale')),
        );
    }
}
