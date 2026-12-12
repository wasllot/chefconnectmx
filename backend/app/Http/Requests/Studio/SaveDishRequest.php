<?php

declare(strict_types=1);

namespace App\Http\Requests\Studio;

use App\Application\UseCases\Studio\SaveDishInput;
use App\Domain\Ally\DishCategory;
use App\Domain\Shared\Locale;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * `POST /ally/dishes`: `SaveDishInput` sin `actor` — `{ sourceLocale, dishId, category, name, description, retranslate? }`
 * (`dishId: null` crea uno nuevo). Que el nombre no quede vacío lo decide el caso de uso.
 */
final class SaveDishRequest extends AllyRequest
{
    /** @return array<string, list<string|ValidationRule|\Stringable>> */
    public function rules(): array
    {
        return [
            'sourceLocale' => ['required', 'string', Rule::enum(Locale::class)],
            'dishId' => ['nullable', 'string', 'max:64'],
            'category' => ['required', 'string', Rule::enum(DishCategory::class)],
            ...self::localizedRules('name'),
            ...self::localizedRules('description'),
            'retranslate' => ['sometimes', 'boolean'],
        ];
    }

    public function toInput(): SaveDishInput
    {
        return new SaveDishInput(
            actor: $this->actor(),
            sourceLocale: Locale::from(self::asString($this->validated('sourceLocale'))),
            dishId: self::asStringOrNull($this->validated('dishId')),
            category: DishCategory::from(self::asString($this->validated('category'))),
            name: $this->localized('name'),
            description: $this->localized('description'),
            retranslate: $this->boolean('retranslate'),
        );
    }
}
