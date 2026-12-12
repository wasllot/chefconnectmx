<?php

declare(strict_types=1);

namespace App\Http\Presenters\Panels;

use App\Domain\Shared\MexicoTime;
use DateTimeImmutable;
use Illuminate\Http\Response;

/**
 * Descarga CSV de los paneles: BOM UTF-8 (Excel lo necesita para leer los acentos), `text/csv; charset=utf-8` y
 * `Content-Disposition: attachment; filename="chefconnect-<nombre>-<AAAAMMDD>.csv"` con la fecha local de México. Siempre
 * responde el archivo, aunque el cliente pida JSON.
 */
final class CsvFile
{
    public const UTF8_BOM = "\xEF\xBB\xBF";

    public static function download(string $csv, string $name, DateTimeImmutable $now): Response
    {
        $date = $now->setTimezone(MexicoTime::zone())->format('Ymd');

        return new Response(self::UTF8_BOM.$csv, Response::HTTP_OK, [
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => "attachment; filename=\"chefconnect-{$name}-{$date}.csv\"",
            'Cache-Control' => 'no-store',
        ]);
    }
}
