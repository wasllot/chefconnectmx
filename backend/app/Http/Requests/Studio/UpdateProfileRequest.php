<?php

declare(strict_types=1);

namespace App\Http\Requests\Studio;

use App\Application\UseCases\Studio\UpdateAllyProfileInput;
use App\Domain\Shared\Locale;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * `PATCH /ally/profile`: `UpdateAllyProfileInput` sin `actor` — `{ sourceLocale, headline, bio, languages, transport,
 * certifications, specialConditions, maxEventsPerWeek, zoneIds, cuisineIds, retranslate? }`. El rango del máximo semanal y que
 * las zonas y cocinas existan lo decide el caso de uso.
 */
final class UpdateProfileRequest extends AllyRequest
{
    /** @return array<string, list<string|ValidationRule|\Stringable>> */
    public function rules(): array
    {
        return [
            'sourceLocale' => ['required', 'string', Rule::enum(Locale::class)],
            ...self::localizedRules('headline'),
            ...self::localizedRules('bio', 5000),
            // El caso de uso recorta, descarta vacíos y guarda hasta 8; aquí solo se acota el tamaño de la petición.
            'languages' => ['present', 'array', 'max:50'],
            'languages.*' => ['nullable', 'string', 'max:100'],
            'transport' => ['nullable', 'string', 'max:'.self::TEXT_MAX],
            'certifications' => ['nullable', 'string', 'max:'.self::TEXT_MAX],
            'specialConditions' => ['nullable', 'string', 'max:'.self::TEXT_MAX],
            'maxEventsPerWeek' => ['required', ...self::intRules()],
            'zoneIds' => ['present', 'array', 'max:50'],
            'zoneIds.*' => ['required', 'string', 'max:64'],
            'cuisineIds' => ['present', 'array', 'max:50'],
            'cuisineIds.*' => ['required', 'string', 'max:64'],
            'retranslate' => ['sometimes', 'boolean'],
        ];
    }

    public function toInput(): UpdateAllyProfileInput
    {
        return new UpdateAllyProfileInput(
            actor: $this->actor(),
            sourceLocale: Locale::from(self::asString($this->validated('sourceLocale'))),
            headline: $this->localized('headline'),
            bio: $this->localized('bio'),
            languages: self::asStrings($this->validated('languages')),
            transport: self::asStringOrNull($this->validated('transport')),
            certifications: self::asStringOrNull($this->validated('certifications')),
            specialConditions: self::asStringOrNull($this->validated('specialConditions')),
            maxEventsPerWeek: (int) self::asString($this->validated('maxEventsPerWeek')),
            zoneIds: self::asStrings($this->validated('zoneIds')),
            cuisineIds: self::asStrings($this->validated('cuisineIds')),
            retranslate: $this->boolean('retranslate'),
        );
    }
}
