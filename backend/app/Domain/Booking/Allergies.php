<?php

declare(strict_types=1);

namespace App\Domain\Booking;

use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\Result;
use App\Domain\Shared\Text;

/**
 * Alergias declaradas en una solicitud (P-05): alérgenos de la lista cerrada y su gravedad. El texto libre sigue siendo
 * `dietaryRestrictions` de la reserva.
 *
 * Invariantes: con alérgenos la gravedad es leve o grave; sin alérgenos, `none`; «otro» exige describirlo en el texto libre.
 * Los alérgenos se guardan sin repetir y en el orden canónico de `Allergen`.
 */
final readonly class Allergies
{
    /**
     * @param  list<Allergen>  $allergens
     */
    private function __construct(
        public array $allergens,
        public AllergySeverity $severity,
    ) {}

    public static function none(): self
    {
        return new self([], AllergySeverity::None);
    }

    /**
     * Valida lo que declaró el comensal.
     *
     * @param  list<Allergen>  $allergens
     * @return Result<Allergies>
     */
    public static function declare(array $allergens, AllergySeverity $severity, ?string $description): Result
    {
        $canonical = self::canonical($allergens);

        if ($canonical === [] && $severity !== AllergySeverity::None) {
            return Result::fail(ErrorCode::AllergyDetailsInvalid, 'Indica qué alérgenos corresponden a esa gravedad', ['field' => 'allergens']);
        }
        if ($canonical !== [] && $severity === AllergySeverity::None) {
            return Result::fail(ErrorCode::AllergyDetailsInvalid, 'Indica la gravedad de las alergias', ['field' => 'allergySeverity']);
        }
        if (in_array(Allergen::Other, $canonical, true) && ($description === null || Text::trim($description) === '')) {
            return Result::fail(ErrorCode::AllergyDetailsInvalid, 'Describe el alérgeno «otro» en el texto libre', ['field' => 'dietaryRestrictions']);
        }

        return Result::ok(new self($canonical, $severity));
    }

    /**
     * Rehidrata lo guardado (sin volver a validar: se validó al crear la solicitud).
     *
     * @param  list<Allergen>  $allergens
     */
    public static function rehydrate(array $allergens, AllergySeverity $severity): self
    {
        return new self(self::canonical($allergens), $severity);
    }

    public function isEmpty(): bool
    {
        return $this->allergens === [];
    }

    /** @return list<string> */
    public function codes(): array
    {
        return array_map(static fn (Allergen $allergen): string => $allergen->value, $this->allergens);
    }

    /**
     * Sin repetir y en el orden de `Allergen::cases()`.
     *
     * @param  list<Allergen>  $allergens
     * @return list<Allergen>
     */
    private static function canonical(array $allergens): array
    {
        return array_values(array_filter(Allergen::cases(), static fn (Allergen $case): bool => in_array($case, $allergens, true)));
    }
}
