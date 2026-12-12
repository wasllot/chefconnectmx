<?php

declare(strict_types=1);

namespace App\Http\Requests\Studio;

use App\Application\Ports\StudioTier;
use App\Application\UseCases\Studio\PackageCourseInput;
use App\Application\UseCases\Studio\SavePackageInput;
use App\Domain\Catalog\CourseMode;
use App\Domain\Catalog\PackageInclusion;
use App\Domain\Catalog\PackageInclusions;
use App\Domain\Shared\Locale;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * `PUT /ally/packages`: `SavePackageInput` sin `actor` — `{ sourceLocale, packageId, name, description, pairing,
 * includedEquipment, durationMinutes, minGuests, maxGuests, courses: [{ name, mode, chooseCount, dishIds }],
 * tiers: [{ minGuests, maxGuests, priceCents }], retranslate?, inclusions?, inclusionsNote? }` (`packageId: null` crea uno
 * nuevo). `inclusions` es el mapa `concepto → incluido` de la lista cerrada `PackageInclusion` (P-01; una clave desconocida es
 * error de forma) e `inclusionsNote` un `{ es, en }`; si no vienen, el caso de uso conserva los del paquete.
 *
 * Mismos límites de forma que el editor de paquetes del front anterior (hasta 8 tiempos y 12 escalones, platillos por UUID,
 * precio por persona de 0 a $1,000,000 en centavos enteros). Que el paquete esté bien armado (tiempos, "elige N", escalones sin
 * huecos ni traslapes, máximo de paquetes) lo decide el caso de uso con las reglas del dominio.
 */
final class SavePackageRequest extends AllyRequest
{
    /** Precio por persona máximo: $1,000,000 en centavos. */
    private const MAX_PRICE_CENTS = 100_000_000;

    /** @return array<string, list<string|ValidationRule|\Stringable>> */
    public function rules(): array
    {
        return [
            'sourceLocale' => ['required', 'string', Rule::enum(Locale::class)],
            'packageId' => ['nullable', 'string', 'max:64'],
            ...self::localizedRules('name'),
            ...self::localizedRules('description'),
            ...self::localizedRules('pairing'),
            ...self::localizedRules('includedEquipment'),
            'durationMinutes' => ['required', ...self::intRules()],
            'minGuests' => ['required', ...self::intRules()],
            'maxGuests' => ['required', ...self::intRules()],
            'courses' => ['present', 'array', 'max:8'],
            'courses.*' => ['required', 'array'],
            ...self::localizedRules('courses.*.name'),
            'courses.*.mode' => ['required', 'string', Rule::enum(CourseMode::class)],
            'courses.*.chooseCount' => ['nullable', ...self::intRules()],
            'courses.*.dishIds' => ['present', 'array', 'max:50'],
            'courses.*.dishIds.*' => ['required', 'string', 'uuid'],
            'tiers' => ['present', 'array', 'max:12'],
            'tiers.*' => ['required', 'array'],
            'tiers.*.minGuests' => ['required', ...self::intRules()],
            'tiers.*.maxGuests' => ['required', ...self::intRules()],
            'tiers.*.priceCents' => ['required', 'integer', 'min:0', 'max:'.self::MAX_PRICE_CENTS],
            'retranslate' => ['sometimes', 'boolean'],
            'inclusions' => ['sometimes', 'nullable', 'array:'.implode(',', array_map(
                static fn (PackageInclusion $item): string => $item->value,
                PackageInclusion::cases(),
            ))],
            'inclusions.*' => ['required', 'boolean'],
            'inclusionsNote' => ['sometimes', 'nullable', 'array'],
            'inclusionsNote.es' => ['sometimes', 'nullable', 'string', 'max:'.self::TEXT_MAX],
            'inclusionsNote.en' => ['sometimes', 'nullable', 'string', 'max:'.self::TEXT_MAX],
        ];
    }

    public function toInput(): SavePackageInput
    {
        return new SavePackageInput(
            actor: $this->actor(),
            sourceLocale: Locale::from(self::asString($this->validated('sourceLocale'))),
            packageId: self::asStringOrNull($this->validated('packageId')),
            name: $this->localized('name'),
            description: $this->localized('description'),
            pairing: $this->localized('pairing'),
            includedEquipment: $this->localized('includedEquipment'),
            durationMinutes: self::asInt($this->validated('durationMinutes')),
            minGuests: self::asInt($this->validated('minGuests')),
            maxGuests: self::asInt($this->validated('maxGuests')),
            courses: array_map(self::course(...), self::items($this->validated('courses'))),
            tiers: array_map(self::tier(...), self::items($this->validated('tiers'))),
            retranslate: $this->boolean('retranslate'),
            inclusions: self::inclusions($this->validated('inclusions')),
            inclusionsNote: is_array($this->validated('inclusionsNote')) ? $this->localized('inclusionsNote') : null,
        );
    }

    /** Mapa `concepto → incluido` ya validado (booleanos de Laravel: `true`, `1`, `"1"`…) → inclusiones; `null` = no vino. */
    private static function inclusions(mixed $value): ?PackageInclusions
    {
        if (! is_array($value)) {
            return null;
        }

        return PackageInclusions::fromMap(array_map(
            static fn (mixed $included): bool => filter_var($included, FILTER_VALIDATE_BOOL),
            $value,
        ));
    }

    /** @param  array<array-key, mixed>  $course */
    private static function course(array $course): PackageCourseInput
    {
        $chooseCount = $course['chooseCount'] ?? null;

        return new PackageCourseInput(
            name: self::toLocalized($course['name'] ?? null),
            mode: CourseMode::from(self::asString($course['mode'] ?? null)),
            chooseCount: $chooseCount === null ? null : self::asInt($chooseCount),
            dishIds: self::asStrings($course['dishIds'] ?? []),
        );
    }

    /** @param  array<array-key, mixed>  $tier */
    private static function tier(array $tier): StudioTier
    {
        return new StudioTier(
            minGuests: self::asInt($tier['minGuests'] ?? null),
            maxGuests: self::asInt($tier['maxGuests'] ?? null),
            priceCents: self::asInt($tier['priceCents'] ?? null),
        );
    }

    /**
     * Elementos (objetos) de una lista ya validada.
     *
     * @return list<array<array-key, mixed>>
     */
    private static function items(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, is_array(...))) : [];
    }

    private static function asInt(mixed $value): int
    {
        return (int) self::asString($value);
    }
}
