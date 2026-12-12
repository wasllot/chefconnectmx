<?php

declare(strict_types=1);

namespace App\Domain\Booking;

/**
 * Alérgenos que el comensal puede declarar (P-05): los 14 de declaración obligatoria más «otro» (que exige describirlo en
 * el texto libre). El orden de los casos es el canónico: así se guardan y se muestran.
 */
enum Allergen: string
{
    case Gluten = 'gluten';
    case Crustaceans = 'crustaceans';
    case Egg = 'egg';
    case Fish = 'fish';
    case Peanut = 'peanut';
    case Soy = 'soy';
    case Dairy = 'dairy';
    case TreeNuts = 'tree_nuts';
    case Celery = 'celery';
    case Mustard = 'mustard';
    case Sesame = 'sesame';
    case Sulphites = 'sulphites';
    case Molluscs = 'molluscs';
    case Lupin = 'lupin';
    case Other = 'other';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $allergen): string => $allergen->value, self::cases());
    }
}
