<?php

declare(strict_types=1);

namespace App\Domain\Cms;

/**
 * Dónde está un texto dentro del contenido: el nombre de la propiedad (`answer`), el tipo de bloque (`Faq`, o `root` para las
 * propiedades de la página), la ruta del campo sin índices (`items[].answer`) y la ruta completa (`puck.content[3].props.items[0].answer`).
 */
final readonly class StringSite
{
    public function __construct(
        public string $key,
        public string $blockType,
        public string $fieldPath,
        public string $path,
    ) {}
}
