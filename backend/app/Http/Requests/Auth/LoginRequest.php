<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\Application\UseCases\Identity\SignInInput;
use Illuminate\Foundation\Http\FormRequest;

/** `POST /auth/login`: `{ email, password }` (mismos límites que `loginSchema` del TS). */
final class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'min:3', 'max:254'],
            'password' => ['required', 'string', 'max:200'],
        ];
    }

    public function toInput(): SignInInput
    {
        return new SignInInput(
            email: (string) $this->validated('email'),
            password: (string) $this->validated('password'),
        );
    }
}
