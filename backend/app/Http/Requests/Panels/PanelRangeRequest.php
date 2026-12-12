<?php

declare(strict_types=1);

namespace App\Http\Requests\Panels;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Periodo opcional de un panel (`from`/`to`, fechas locales `YYYY-MM-DD`) y, en los paneles del aliado, `allyId` (solo lo usa el
 * administrador). El tope de días y los valores por omisión los decide cada caso de uso.
 */
final class PanelRangeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', ...($this->filled('from') ? ['after_or_equal:from'] : [])],
            'allyId' => ['nullable', 'uuid'],
        ];
    }

    public function from(): ?string
    {
        return self::stringOrNull($this->validated('from'));
    }

    public function to(): ?string
    {
        return self::stringOrNull($this->validated('to'));
    }

    public function allyId(): ?string
    {
        $allyId = self::stringOrNull($this->validated('allyId'));

        return $allyId === null ? null : strtolower($allyId);
    }

    private static function stringOrNull(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
