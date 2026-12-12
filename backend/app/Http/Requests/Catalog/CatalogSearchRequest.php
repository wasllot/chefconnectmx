<?php

declare(strict_types=1);

namespace App\Http\Requests\Catalog;

use App\Application\ReadModels\CatalogFilters;
use App\Domain\Ally\AllyType;
use App\Domain\Shared\Money;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * `GET /catalog/allies`: los filtros de `CatalogFilters` como parámetros de la URL, todos opcionales. Los precios llegan en
 * centavos (enteros) y la fecha como fecha local `YYYY-MM-DD`.
 */
final class CatalogSearchRequest extends FormRequest
{
    /** Mayor página que se puede pedir de una vez. */
    public const MAX_LIMIT = 100;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string|ValidationRule|\Stringable>> */
    public function rules(): array
    {
        return [
            'type' => ['nullable', 'string', Rule::enum(AllyType::class)],
            'zoneSlug' => ['nullable', 'string', 'max:120'],
            'cuisineSlug' => ['nullable', 'string', 'max:120'],
            'guests' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'date' => ['nullable', 'string', 'date_format:Y-m-d'],
            'minPricePerPerson' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'maxPricePerPerson' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'excludeAllyId' => ['nullable', 'string', 'uuid'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_LIMIT],
            'offset' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ];
    }

    public function filters(): CatalogFilters
    {
        $type = $this->validated('type');
        $minPrice = $this->optionalInt('minPricePerPerson');
        $maxPrice = $this->optionalInt('maxPricePerPerson');

        return new CatalogFilters(
            type: is_string($type) ? AllyType::from($type) : null,
            zoneSlug: $this->optionalString('zoneSlug'),
            cuisineSlug: $this->optionalString('cuisineSlug'),
            guests: $this->optionalInt('guests'),
            date: $this->optionalString('date'),
            minPricePerPerson: $minPrice === null ? null : Money::fromCents($minPrice),
            maxPricePerPerson: $maxPrice === null ? null : Money::fromCents($maxPrice),
            excludeAllyId: $this->optionalString('excludeAllyId'),
            limit: $this->optionalInt('limit'),
            offset: $this->optionalInt('offset'),
        );
    }

    private function optionalString(string $key): ?string
    {
        $value = $this->validated($key);

        return is_string($value) && $value !== '' ? $value : null;
    }

    private function optionalInt(string $key): ?int
    {
        $value = $this->validated($key);

        return $value === null || $value === '' ? null : (int) $value;
    }
}
