<?php

declare(strict_types=1);

namespace App\Domain\Shared;

/** Idiomas de la interfaz y del contenido público (RF-20). */
enum Locale: string
{
    case Es = 'es';
    case En = 'en';

    /** Idioma por defecto (`DEFAULT_LOCALE` del TS). */
    public static function default(): self
    {
        return self::Es;
    }

    /** ¿El valor es un código de idioma soportado? (`isLocale` del TS). */
    public static function isValid(mixed $value): bool
    {
        return is_string($value) && self::tryFrom($value) !== null;
    }

    /** El otro idioma (para caer al contenido del idioma alterno si falta una traducción). */
    public function other(): self
    {
        return match ($this) {
            self::Es => self::En,
            self::En => self::Es,
        };
    }
}
