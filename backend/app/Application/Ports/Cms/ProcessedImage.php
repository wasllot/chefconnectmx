<?php

declare(strict_types=1);

namespace App\Application\Ports\Cms;

/** Resultado de procesar una imagen subida: dimensiones reales (ya orientada), color dominante y derivados. */
final readonly class ProcessedImage
{
    /** @param  list<DerivedImage>  $derived */
    public function __construct(
        public int $width,
        public int $height,
        public ?string $dominantColor,
        public array $derived,
    ) {}
}
