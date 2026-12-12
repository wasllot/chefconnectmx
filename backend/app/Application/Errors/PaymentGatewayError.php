<?php

declare(strict_types=1);

namespace App\Application\Errors;

use RuntimeException;
use Throwable;

/**
 * Fallo técnico de la pasarela de pagos (red, credenciales, respuesta inesperada). Lo lanzan los adaptadores de
 * `PaymentGateway`; los casos de uso lo traducen al código de negocio `payment_gateway_failure`.
 */
final class PaymentGatewayError extends RuntimeException
{
    public function __construct(string $message, ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
