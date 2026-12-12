<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\Application\Actor;
use App\Application\UseCases\Identity\UpdatePasswordInput;
use Illuminate\Foundation\Http\FormRequest;

/** `PUT /auth/password`: `{ newPassword }`. Menos de 8 caracteres es `weak_password` (lo decide el caso de uso). */
final class UpdatePasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'newPassword' => ['required', 'string', 'max:200'],
        ];
    }

    public function toInput(Actor $actor): UpdatePasswordInput
    {
        return new UpdatePasswordInput(
            actor: $actor,
            newPassword: (string) $this->validated('newPassword'),
            currentAccessToken: $this->bearerToken(),
        );
    }
}
