<?php

declare(strict_types=1);

namespace App\Domain\Ally;

use App\Domain\Shared\Locale;

/** Tipo de aliado verificado de la comunidad. */
enum AllyType: string
{
    case Chef = 'chef';
    case Mixologist = 'mixologist';
    case Sommelier = 'sommelier';

    /** ¿El valor es un tipo de aliado válido? (`isAllyType` del TS). */
    public static function isValid(mixed $value): bool
    {
        return is_string($value) && self::tryFrom($value) !== null;
    }

    /** Segmento de URL por idioma: /es/mixologo/ana-lopez y /en/mixologist/ana-lopez. */
    public function urlSegment(Locale $locale): string
    {
        return match ($locale) {
            Locale::Es => match ($this) {
                self::Chef => 'chef',
                self::Mixologist => 'mixologo',
                self::Sommelier => 'sommelier',
            },
            Locale::En => match ($this) {
                self::Chef => 'chef',
                self::Mixologist => 'mixologist',
                self::Sommelier => 'sommelier',
            },
        };
    }

    /** Resuelve un segmento de URL (de cualquier idioma, sin distinguir mayúsculas) al tipo de aliado. */
    public static function fromUrlSegment(string $segment): ?self
    {
        $normalized = mb_strtolower($segment);
        foreach (Locale::cases() as $locale) {
            foreach (self::cases() as $type) {
                if ($type->urlSegment($locale) === $normalized) {
                    return $type;
                }
            }
        }

        return null;
    }
}
