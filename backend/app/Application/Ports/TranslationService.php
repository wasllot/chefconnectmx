<?php

declare(strict_types=1);

namespace App\Application\Ports;

use App\Domain\Shared\Locale;
use Throwable;

/** Traducción asistida (API de Claude). Es "mejor esfuerzo": si falla, el otro idioma se deja vacío. */
interface TranslationService
{
    /**
     * Traduce varios textos de un idioma a otro, conservando nombres propios, platillos y tono culinario.
     *
     * @param  array<string, string>  $fields  Clave → texto en `$from`.
     * @return array<string, string> Clave → texto en `$to`. Puede omitir claves (respuesta parcial).
     *
     * @throws Throwable si el servicio falla (`Translations::complete` lo atrapa y conserva el texto sin traducir)
     */
    public function translate(array $fields, Locale $from, Locale $to): array;
}
