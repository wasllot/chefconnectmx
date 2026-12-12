<?php

declare(strict_types=1);

namespace App\Infrastructure\Media;

use App\Application\Ports\Cms\DerivedImage;
use App\Application\Ports\Cms\ImageInfo;
use App\Application\Ports\Cms\ImageProcessor;
use App\Application\Ports\Cms\ProcessedImage;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;

/**
 * Derivados de imágenes con Intervention Image 3 (GD): respeta la orientación EXIF, elimina metadatos de los derivados (GPS
 * incluido), nunca amplía y codifica WebP. El color dominante es el promedio de la imagen reducida a 1×1 px (para el marcador
 * de posición mientras carga).
 */
final class InterventionImageProcessor implements ImageProcessor
{
    private const WEBP_QUALITY = 80;

    private readonly ImageManager $manager;

    public function __construct()
    {
        $this->manager = new ImageManager(new Driver, autoOrientation: true, decodeAnimation: false, strip: true);
    }

    public function dimensions(string $bytes): ?ImageInfo
    {
        $size = @getimagesizefromstring($bytes);

        return is_array($size) && $size[0] > 0 && $size[1] > 0 ? new ImageInfo($size[0], $size[1]) : null;
    }

    public function process(string $bytes, callable $widthsFor): ProcessedImage
    {
        $image = $this->manager->read($bytes);
        $width = $image->width();
        $height = $image->height();
        $widths = $widthsFor($width);
        rsort($widths);

        $derived = [];
        foreach ($widths as $target) {
            // De mayor a menor sobre la misma imagen: cada reducción parte de la anterior (más rápido, sin pérdida visible).
            $image->scaleDown(width: $target);
            $encoded = $image->toWebp(quality: self::WEBP_QUALITY);
            $derived[] = new DerivedImage($image->width(), $image->height(), 'webp', $encoded->toString());
        }
        usort($derived, static fn (DerivedImage $a, DerivedImage $b): int => $a->width <=> $b->width);

        $dominant = $image->resize(1, 1)->pickColor(0, 0)->toHex('#');

        return new ProcessedImage($width, $height, strtolower($dominant), $derived);
    }
}
