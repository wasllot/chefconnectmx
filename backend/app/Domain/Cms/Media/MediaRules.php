<?php

declare(strict_types=1);

namespace App\Domain\Cms\Media;

use App\Domain\Cms\CmsError;
use App\Domain\Shared\Result;
use App\Domain\Shared\Text;

/** Reglas de la biblioteca de medios: escala de derivados, límites de textos y del punto focal. */
final class MediaRules
{
    /** Anchos de los derivados WebP (§6.3). */
    public const VARIANT_WIDTHS = [640, 1024, 1600, 2400];

    /** Píxeles máximos de una imagen (defensa contra "bombas" de descompresión). */
    public const MAX_PIXELS = 40_000_000;

    public const MAX_ALT = 300;

    public const MAX_TITLE = 200;

    public const MAX_CAPTION = 1000;

    public const MAX_FOLDER_NAME = 120;

    /**
     * Anchos a derivar: los de la escala menores que el original, más el ancho original si es menor que 2400 (para tener la
     * versión WebP a tamaño completo). Nunca se amplía una imagen.
     *
     * @return list<int>
     */
    public static function variantWidths(int $originalWidth): array
    {
        if ($originalWidth <= 0) {
            return [];
        }
        $widths = array_values(array_filter(self::VARIANT_WIDTHS, static fn (int $w): bool => $w < $originalWidth));
        $largest = self::VARIANT_WIDTHS[count(self::VARIANT_WIDTHS) - 1];
        if ($originalWidth <= $largest) {
            $widths[] = $originalWidth;
        } elseif (! in_array($largest, $widths, true)) {
            $widths[] = $largest;
        }

        return $widths;
    }

    /** @return Result<int> */
    public static function focal(int $value, string $field): Result
    {
        return $value < 0 || $value > 100
            ? CmsError::invalid($field, 'El punto focal va de 0 a 100', 'invalid_focal_point')
            : Result::ok($value);
    }

    /** @return Result<string> */
    public static function folderName(string $name): Result
    {
        $name = Text::trim($name);

        return $name === '' || mb_strlen($name) > self::MAX_FOLDER_NAME || preg_match('#[/\\\\]#', $name) === 1
            ? CmsError::invalid('name', 'El nombre de la carpeta es obligatorio, sin "/" y de hasta '.self::MAX_FOLDER_NAME.' caracteres', 'invalid_folder_name')
            : Result::ok($name);
    }

    /** Nombre original para mostrar: sin ruta ni caracteres de control, hasta 255 caracteres. */
    public static function displayName(string $fileName): string
    {
        $base = basename(str_replace('\\', '/', $fileName));
        $clean = Text::trim((string) preg_replace('/[\x00-\x1F\x7F]/u', '', $base));

        return mb_substr($clean === '' ? 'archivo' : $clean, 0, 255);
    }
}
