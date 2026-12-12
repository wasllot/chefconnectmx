<?php

declare(strict_types=1);

namespace App\Http\Requests\Panels;

use Illuminate\Foundation\Http\FormRequest;

/** `GET /panel/ally/calendar`: rango obligatorio (`from`/`to`, fechas locales) y `allyId` opcional para el administrador. */
final class CalendarRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'allyId' => ['nullable', 'uuid'],
        ];
    }

    public function from(): string
    {
        return (string) $this->validated('from');
    }

    public function to(): string
    {
        return (string) $this->validated('to');
    }

    public function allyId(): ?string
    {
        $allyId = $this->validated('allyId');

        return is_string($allyId) && $allyId !== '' ? strtolower($allyId) : null;
    }
}
