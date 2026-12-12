<?php

declare(strict_types=1);

namespace App\Application\Ports\Cms;

/** Un derivado codificado (WebP) listo para guardar. */
final readonly class DerivedImage
{
    public function __construct(
        public int $width,
        public int $height,
        public string $format,
        /** Contenido binario. */
        public string $bytes,
    ) {}
}
