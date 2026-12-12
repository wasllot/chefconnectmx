<?php

declare(strict_types=1);

namespace App\Application\Ports;

use App\Application\Errors\PaymentGatewayError;
use App\Domain\Payment\PaymentSnapshot;
use App\Domain\Shared\Money;

/**
 * Pasarela de pagos (Mercado Pago Checkout Pro). El comensal paga en la página de la pasarela.
 * Todas las operaciones lanzan `PaymentGatewayError` ante un fallo técnico.
 */
interface PaymentGateway
{
    /**
     * Crea el enlace de pago.
     *
     * @throws PaymentGatewayError
     */
    public function createCheckout(CheckoutRequest $request): Checkout;

    /**
     * Consulta el estado real del pago a la pasarela: nunca se confía en el cuerpo del webhook.
     *
     * @throws PaymentGatewayError
     */
    public function getPayment(string $providerPaymentId): PaymentSnapshot;

    /**
     * Reembolsa (total o parcialmente) un pago y devuelve el id del reembolso en la pasarela.
     *
     * @param  string  $idempotencyKey  Misma llave → misma operación: reintentar no reembolsa dos veces.
     *
     * @throws PaymentGatewayError
     */
    public function refund(string $providerPaymentId, Money $amount, string $idempotencyKey): string;
}
