<?php

declare(strict_types=1);

namespace App\Application\ReadModels;

use App\Domain\Shared\Money;

/**
 * Total estimado de un aliado para un número de invitados (P-01): el total más bajo y el más alto entre sus paquetes activos
 * que admiten a ese grupo, con el escalón de precio que le toca. Lo calcula el servidor con los precios publicados; es una
 * referencia (el total definitivo se cotiza al enviar la solicitud).
 */
final readonly class GuestEstimate
{
    public function __construct(
        public int $guests,
        public Money $from,
        public Money $to,
    ) {}
}
