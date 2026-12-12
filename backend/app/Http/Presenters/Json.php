<?php

declare(strict_types=1);

namespace App\Http\Presenters;

use App\Domain\Shared\LocalizedText;
use App\Domain\Shared\Money;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

/**
 * Ayudantes de serialización comunes a todos los presentadores (sección «Serialización» de docs/API.md):
 *
 * - Fecha → cadena ISO‑8601 en UTC con milisegundos y `Z` (`"2027-01-10T18:00:00.000Z"`, como `Date.toISOString()`).
 * - `Money` → entero en centavos (nunca decimales).
 * - `LocalizedText` → `{ "es": "…", "en": "…" }`.
 *
 * Todos aceptan null y devuelven null: en el JSON las claves sin valor van como `null` explícito, nunca se omiten.
 */
final class Json
{
    public static function date(?DateTimeInterface $value): ?string
    {
        return $value === null
            ? null
            : DateTimeImmutable::createFromInterface($value)
                ->setTimezone(new DateTimeZone('UTC'))
                ->format('Y-m-d\TH:i:s.v\Z');
    }

    public static function money(?Money $value): ?int
    {
        return $value?->cents;
    }

    /** @return array{es: string, en: string} */
    public static function text(LocalizedText $value): array
    {
        return ['es' => $value->es, 'en' => $value->en];
    }

    /**
     * Como `text`, para los textos opcionales (`LocalizedText | null` en el TS).
     *
     * @return array{es: string, en: string}|null
     */
    public static function textOrNull(?LocalizedText $value): ?array
    {
        return $value === null ? null : self::text($value);
    }
}
