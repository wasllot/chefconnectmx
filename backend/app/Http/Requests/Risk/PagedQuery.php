<?php

declare(strict_types=1);

namespace App\Http\Requests\Risk;

use App\Application\ReadModels\Panels\PageRequest;
use Closure;

/**
 * Paginación y búsqueda de las tablas de dinero y riesgo (mismas reglas que las tablas de los paneles: `page` desde 1, `perPage`
 * 1–100, `q` hasta 100 caracteres) y listas separadas por comas.
 */
trait PagedQuery
{
    /** @return array<string, list<string>> */
    protected static function pageRules(): array
    {
        return [
            'page' => ['nullable', 'integer', 'min:1'],
            'perPage' => ['nullable', 'integer', 'min:1', 'max:'.PageRequest::MAX_PER_PAGE],
            'q' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function pageRequest(): PageRequest
    {
        return new PageRequest(
            page: (int) ($this->validated('page') ?? 1),
            perPage: (int) ($this->validated('perPage') ?? PageRequest::DEFAULT_PER_PAGE),
            q: $this->text('q'),
        );
    }

    protected function text(string $key): ?string
    {
        $value = $this->validated($key);

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    /** @return list<string> */
    protected function list(string $key): array
    {
        $value = $this->text($key);

        return $value === null ? [] : array_values(array_unique(array_filter(array_map('trim', explode(',', $value)), static fn (string $v): bool => $v !== '')));
    }

    /**
     * Regla: lista separada por comas cuyos elementos están todos en `$allowed`.
     *
     * @param  list<string>  $allowed
     */
    protected static function listOf(array $allowed): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail) use ($allowed): void {
            foreach (explode(',', (string) $value) as $item) {
                $item = trim($item);
                if ($item !== '' && ! in_array($item, $allowed, true)) {
                    $fail("El valor {$item} no es válido para {$attribute}.");
                }
            }
        };
    }
}
