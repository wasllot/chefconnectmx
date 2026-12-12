<?php

declare(strict_types=1);

namespace App\Domain\Seo\Redirects;

/**
 * Resultado de seguir las redirecciones desde una ruta: los saltos y si hay bucle (vuelve a una ruta ya visitada o pasa del máximo
 * de saltos, p. ej. un prefijo que se redirige dentro de sí mismo).
 */
final readonly class RedirectTrace
{
    /** @param  list<RedirectHop>  $chain */
    public function __construct(
        public array $chain,
        public bool $loop,
    ) {}

    /** ¿Es una cadena (más de un salto)? Conviene apuntar directo al destino final. */
    public function isChain(): bool
    {
        return count($this->chain) > 1;
    }
}
