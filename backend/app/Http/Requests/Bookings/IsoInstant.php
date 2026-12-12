<?php

declare(strict_types=1);

namespace App\Http\Requests\Bookings;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Instantes que llegan en el cuerpo de las peticiones de reservas: ISO‑8601 **con zona** (`Z` u `±HH:MM`), como los produce
 * `Date.toISOString()` del front (`"2027-02-10T01:00:00.000Z"`). Sin zona serían ambiguos (¿hora de México o UTC?), así que no
 * se aceptan.
 */
final class IsoInstant
{
    /** Patrón para la regla `regex:` de las peticiones. */
    public const PATTERN = '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2}(\.\d{1,6})?)?(Z|[+-]\d{2}:?\d{2})$/D';

    /** @return list<string> Reglas de validación de un instante obligatorio. */
    public static function rules(): array
    {
        return ['required', 'string', 'date', 'regex:'.self::PATTERN];
    }

    /** El instante en UTC (el dominio trabaja siempre en UTC). Solo para valores que ya pasaron `rules()`. */
    public static function parse(string $value): DateTimeImmutable
    {
        return (new DateTimeImmutable($value))->setTimezone(new DateTimeZone('UTC'));
    }
}
