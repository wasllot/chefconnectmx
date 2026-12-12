<?php

declare(strict_types=1);

namespace App\Domain\Cms\Media;

/**
 * Tipos admitidos en la biblioteca de medios, detectados por la **firma real** de los bytes (no por la extensión ni el
 * `Content-Type` del navegador). SVG no se admite nunca (puede llevar JavaScript).
 */
enum MediaType: string
{
    case Jpeg = 'image/jpeg';
    case Png = 'image/png';
    case Webp = 'image/webp';
    case Avif = 'image/avif';
    case Pdf = 'application/pdf';

    public static function detect(string $bytes): ?self
    {
        return match (true) {
            str_starts_with($bytes, '%PDF-') => self::Pdf,
            str_starts_with($bytes, "\xFF\xD8\xFF") => self::Jpeg,
            str_starts_with($bytes, "\x89PNG\r\n\x1A\n") => self::Png,
            strlen($bytes) > 12 && str_starts_with($bytes, 'RIFF') && substr($bytes, 8, 4) === 'WEBP' => self::Webp,
            self::isAvif($bytes) => self::Avif,
            default => null,
        };
    }

    /** ¿Parece un SVG o XML? (para dar un mensaje claro: no se admiten). */
    public static function looksLikeSvg(string $bytes): bool
    {
        $head = strtolower(ltrim(substr($bytes, 0, 2048), "\xEF\xBB\xBF \t\r\n"));

        return str_starts_with($head, '<?xml') || str_contains($head, '<svg');
    }

    public function extension(): string
    {
        return match ($this) {
            self::Jpeg => 'jpg',
            self::Png => 'png',
            self::Webp => 'webp',
            self::Avif => 'avif',
            self::Pdf => 'pdf',
        };
    }

    public function isImage(): bool
    {
        return $this !== self::Pdf;
    }

    /** AVIF: caja ISO-BMFF `ftyp` con la marca `avif`/`avis` (mayor o compatible). */
    private static function isAvif(string $bytes): bool
    {
        if (strlen($bytes) < 16 || substr($bytes, 4, 4) !== 'ftyp') {
            return false;
        }
        $size = unpack('N', substr($bytes, 0, 4));
        $boxSize = is_array($size) ? (int) $size[1] : 0;
        $brands = substr($bytes, 8, max(4, min($boxSize, 64) - 8));

        return in_array(substr($brands, 0, 4), ['avif', 'avis'], true) || str_contains(substr($brands, 8), 'avif');
    }
}
