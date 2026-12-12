<?php

declare(strict_types=1);

namespace App\Application\Ports;

/** Enlace de pago creado en la pasarela. */
final readonly class Checkout
{
    public function __construct(
        public string $url,
        public string $providerReference,
    ) {}
}
