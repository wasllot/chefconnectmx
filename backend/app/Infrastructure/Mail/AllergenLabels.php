<?php

declare(strict_types=1);

namespace App\Infrastructure\Mail;

use App\Domain\Booking\Allergen;
use App\Domain\Booking\AllergySeverity;
use App\Domain\Shared\Locale;

/** Nombres de los alérgenos y de la gravedad para los correos (los de la interfaz viven en `messages/*.json`). */
final class AllergenLabels
{
    private const LABELS = [
        'gluten' => ['Gluten', 'Gluten'],
        'crustaceans' => ['Crustáceos', 'Crustaceans'],
        'egg' => ['Huevo', 'Egg'],
        'fish' => ['Pescado', 'Fish'],
        'peanut' => ['Cacahuate', 'Peanut'],
        'soy' => ['Soya', 'Soy'],
        'dairy' => ['Lácteos', 'Dairy'],
        'tree_nuts' => ['Frutos secos', 'Tree nuts'],
        'celery' => ['Apio', 'Celery'],
        'mustard' => ['Mostaza', 'Mustard'],
        'sesame' => ['Ajonjolí', 'Sesame'],
        'sulphites' => ['Sulfitos', 'Sulphites'],
        'molluscs' => ['Moluscos', 'Molluscs'],
        'lupin' => ['Altramuz', 'Lupin'],
        'other' => ['Otro', 'Other'],
    ];

    public static function label(Allergen $allergen, Locale $locale): string
    {
        return self::LABELS[$allergen->value][$locale === Locale::Es ? 0 : 1];
    }

    /**
     * «Cacahuate, Ajonjolí (alergia grave)».
     *
     * @param  list<Allergen>  $allergens
     */
    public static function describe(array $allergens, AllergySeverity $severity, Locale $locale): string
    {
        $es = $locale === Locale::Es;
        $names = implode(', ', array_map(static fn (Allergen $allergen): string => self::label($allergen, $locale), $allergens));
        $level = match ($severity) {
            AllergySeverity::Severe => $es ? 'alergia grave' : 'severe allergy',
            AllergySeverity::Mild => $es ? 'leve' : 'mild',
            AllergySeverity::None => null,
        };

        return $level === null ? $names : "{$names} ({$level})";
    }
}
