<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Support;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use JsonException;

/**
 * Conversiones entre los valores del dominio y las columnas de MySQL. Todos los repositorios las usan para que fechas y
 * JSON se escriban y lean igual en todas partes.
 *
 * - Fechas: `DATETIME(3)` en UTC, formato `Y-m-d H:i:s.v`.
 * - JSON: las columnas `JSON` siempre llevan un valor (MySQL no admite DEFAULT en ellas): `[]` o `{}` si no hay datos.
 */
final class Sql
{
    private const DATETIME_FORMAT = 'Y-m-d H:i:s.v';

    /** Valor de una columna `DATETIME(3)` a partir de un instante (se convierte a UTC). */
    public static function dateTime(DateTimeInterface $value): string
    {
        return DateTimeImmutable::createFromInterface($value)
            ->setTimezone(new DateTimeZone('UTC'))
            ->format(self::DATETIME_FORMAT);
    }

    public static function dateTimeOrNull(?DateTimeInterface $value): ?string
    {
        return $value === null ? null : self::dateTime($value);
    }

    /** Instante (UTC) de una columna `DATETIME`, o null si la columna es null. */
    public static function toDate(mixed $value): ?DateTimeImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }

        return new DateTimeImmutable((string) $value, new DateTimeZone('UTC'));
    }

    /** Como `toDate`, pero la columna es NOT NULL. */
    public static function requireDate(mixed $value): DateTimeImmutable
    {
        return self::toDate($value) ?? throw new \UnexpectedValueException('Se esperaba una fecha y la columna es null');
    }

    /** JSON para una columna `JSON` (listas, mapas y objetos; los vacíos salen como `[]`). */
    public static function json(mixed $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public static function jsonOrNull(mixed $value): ?string
    {
        return $value === null ? null : self::json($value);
    }

    /**
     * Lista de textos de una columna `JSON`.
     *
     * @return list<string>
     */
    public static function stringList(mixed $value): array
    {
        $decoded = self::decode($value);

        return is_array($decoded) ? array_values(array_map('strval', $decoded)) : [];
    }

    /**
     * Mapa u objeto de una columna `JSON`, o null.
     *
     * @return array<string, mixed>|null
     */
    public static function map(mixed $value): ?array
    {
        $decoded = self::decode($value);

        return is_array($decoded) ? $decoded : null;
    }

    private static function decode(mixed $value): mixed
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_array($value)) {
            return $value;
        }
        try {
            return json_decode((string) $value, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }
    }
}
