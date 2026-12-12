<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Domain\Ally\AllyStatus;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * `GET /admin/applications?status=pending,rejected`: estatus separados por coma (también se acepta `status[]=…`). Sin `status`,
 * las solicitudes pendientes (lo que muestra el panel).
 */
final class ListApplicationsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'status' => ['nullable', static function (string $attribute, mixed $value, Closure $fail): void {
                $values = self::split($value);
                if ($values === null || $values === [] || array_filter($values, static fn (string $v): bool => AllyStatus::tryFrom($v) === null) !== []) {
                    $fail('Estatus no válido');
                }
            }],
        ];
    }

    /** @return list<AllyStatus> */
    public function statuses(): array
    {
        $values = self::split($this->validated('status')) ?? [];
        if ($values === []) {
            return [AllyStatus::Pending];
        }

        return array_map(static fn (string $v): AllyStatus => AllyStatus::from($v), array_values(array_unique($values)));
    }

    /** @return list<string>|null `null` si no es una cadena ni una lista de cadenas */
    private static function split(mixed $value): ?array
    {
        if ($value === null) {
            return [];
        }
        $parts = is_string($value) ? explode(',', $value) : $value;
        if (! is_array($parts)) {
            return null;
        }
        $clean = [];
        foreach ($parts as $part) {
            if (! is_string($part)) {
                return null;
            }
            if (trim($part) !== '') {
                $clean[] = trim($part);
            }
        }

        return $clean;
    }
}
