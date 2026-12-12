<?php

declare(strict_types=1);

namespace App\Http\Requests\Risk;

use Illuminate\Foundation\Http\FormRequest;

/** Cuerpo `{ note }` (liberar una retención de pagos). Que no venga vacía lo decide el caso de uso. */
final class NoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['note' => ['nullable', 'string', 'max:1000']];
    }

    public function note(): string
    {
        return (string) $this->validated('note');
    }
}
