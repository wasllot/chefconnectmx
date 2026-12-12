<?php

declare(strict_types=1);

namespace App\Domain\Cms;

/**
 * Límites del contenido del builder (docs/research/03 §6.4): tamaño del JSON, profundidad de bloques anidados, número de
 * bloques y longitud de textos. Los valores por defecto son los de `shared/cms-blocks.json`.
 */
final readonly class ContentLimits
{
    public function __construct(
        public int $maxBytes = 524288,
        public int $maxDepth = 8,
        public int $maxNodes = 600,
        public int $maxStringLength = 5000,
        public int $maxRichTextLength = 60000,
        /** Anidamiento máximo de objetos/listas dentro de las propiedades de un bloque (defensa contra JSON patológico). */
        public int $maxJsonDepth = 24,
    ) {}
}
