<?php

declare(strict_types=1);

namespace App\Application\Ports\Risk;

use App\Application\Errors\PaymentGatewayError;
use App\Domain\Risk\ChargebackSnapshot;

/** Consulta de contracargos a la pasarela (`GET /v1/chargebacks/{id}` en Mercado Pago). Nunca se confía en el webhook. */
interface ChargebackGateway
{
    /** @throws PaymentGatewayError si la pasarela no responde o la respuesta está incompleta */
    public function getChargeback(string $providerChargebackId): ChargebackSnapshot;
}
