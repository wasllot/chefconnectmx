<?php

declare(strict_types=1);

namespace App\Application\Csv;

/** Escritura segura de CSV (equivale a `csvCell` y `toCsv` de `application/csv.ts`). */
final class Csv
{
    /**
     * Celda segura de CSV. Además de escapar comillas, comas y saltos de línea, neutraliza las "fórmulas": Excel
     * ejecuta una celda que empieza con = + - @ (inyección de fórmulas con texto que escribió un usuario, como un
     * nombre de aliado). Se antepone una comilla para que se lea como texto. Los números (`int`) no se alteran:
     * un -5 real sigue siendo -5.
     */
    public static function cell(string|int $value): string
    {
        $text = (string) $value;
        $safe = is_string($value) && preg_match('/^[=+\-@\t\r]/', $text) === 1 ? "'".$text : $text;

        return preg_match('/[",\r\n]/', $safe) === 1 ? '"'.str_replace('"', '""', $safe).'"' : $safe;
    }

    /**
     * Filas separadas y terminadas con CRLF.
     *
     * @param  list<list<string|int>>  $rows
     */
    public static function toCsv(array $rows): string
    {
        return implode("\r\n", array_map(
            static fn (array $row): string => implode(',', array_map(self::cell(...), $row)),
            $rows,
        ))."\r\n";
    }
}
