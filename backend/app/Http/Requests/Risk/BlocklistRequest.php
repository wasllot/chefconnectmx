<?php

declare(strict_types=1);

namespace App\Http\Requests\Risk;

use Illuminate\Foundation\Http\FormRequest;

/** `POST /admin/clabe-blocklist`: `{ clabe, reason }`. El dígito verificador lo valida el dominio (`invalid_clabe`). */
final class BlocklistRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'clabe' => ['required', 'string', 'max:64'],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function clabe(): string
    {
        return (string) $this->validated('clabe');
    }

    public function reason(): string
    {
        return (string) $this->validated('reason');
    }
}
