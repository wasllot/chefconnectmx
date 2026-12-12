<?php

declare(strict_types=1);

namespace App\Domain\Shared;

/** Quién asume la comisión de Mercado Pago. */
enum GatewayFeeBearer: string
{
    case Diner = 'diner';
    case Ally = 'ally';
    case Platform = 'platform';
}
