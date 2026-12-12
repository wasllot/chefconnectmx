<?php

declare(strict_types=1);

namespace App\Application\Ports\Cms;

use Throwable;

/** Procesamiento de imágenes (derivados WebP, color dominante). */
interface ImageProcessor
{
    /** Ancho y alto por la cabecera, sin decodificar toda la imagen; null si no se puede leer. */
    public function dimensions(string $bytes): ?ImageInfo;

    /**
     * Decodifica (respetando la orientación EXIF), mide, calcula el color dominante y genera un WebP por cada ancho que
     * `$widthsFor` decida para el ancho real (ya orientado) de la imagen.
     *
     * @param  callable(int): list<int>  $widthsFor
     *
     * @throws Throwable si la imagen no se puede decodificar o codificar
     */
    public function process(string $bytes, callable $widthsFor): ProcessedImage;
}
