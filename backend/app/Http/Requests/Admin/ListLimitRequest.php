<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/** Listas del panel con `?limit=` (liquidaciones registradas, reseñas). Sin `limit`, el valor por defecto de cada lista. */
final class ListLimitRequest extends FormRequest
{
    /** Lo más que se puede pedir de una vez. */
    public const MAX_LIMIT = 500;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'limit' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_LIMIT],
        ];
    }

    public function limit(int $default): int
    {
        $limit = $this->validated('limit');

        return $limit === null ? $default : (int) $limit;
    }
}
