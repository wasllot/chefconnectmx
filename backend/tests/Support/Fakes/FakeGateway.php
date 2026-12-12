<?php

declare(strict_types=1);

namespace Tests\Support\Fakes;

use App\Application\Errors\PaymentGatewayError;
use App\Application\Ports\Checkout;
use App\Application\Ports\CheckoutRequest;
use App\Application\Ports\PaymentGateway;
use App\Domain\Payment\PaymentSnapshot;
use App\Domain\Payment\PaymentStatus;
use App\Domain\Shared\Money;
use DateTimeImmutable;
use Tests\Support\Time;

/** Pasarela de pagos simulada (equivale a `FakeGateway` de tests/support/fakes.ts): registra lo pedido y devuelve los pagos programados. */
final class FakeGateway implements PaymentGateway
{
    /** @var list<CheckoutRequest> */
    public array $checkouts = [];

    /** @var list<array{providerPaymentId: string, amount: Money, idempotencyKey: string}> */
    public array $refunds = [];

    public bool $failCheckout = false;

    public bool $failRefund = false;

    /** @var array<string, PaymentSnapshot> */
    private array $payments = [];

    public function createCheckout(CheckoutRequest $request): Checkout
    {
        if ($this->failCheckout) {
            throw new PaymentGatewayError('pasarela caída');
        }
        $this->checkouts[] = $request;

        return new Checkout("https://pay.test/checkout/{$request->folio}", "pref-{$request->folio}");
    }

    public function getPayment(string $providerPaymentId): PaymentSnapshot
    {
        return $this->payments[$providerPaymentId] ?? throw new PaymentGatewayError("pago desconocido {$providerPaymentId}");
    }

    public function refund(string $providerPaymentId, Money $amount, string $idempotencyKey): string
    {
        if ($this->failRefund) {
            throw new PaymentGatewayError('pasarela caída');
        }
        $this->refunds[] = ['providerPaymentId' => $providerPaymentId, 'amount' => $amount, 'idempotencyKey' => $idempotencyKey];

        return "rf-{$idempotencyKey}";
    }

    /** Programa un pago que la pasarela reportará como existente (por omisión: aprobado, $7,800 con $300 de comisión). */
    public function givenPayment(
        string $externalReference,
        string $providerPaymentId = 'MP-1',
        PaymentStatus $status = PaymentStatus::Approved,
        ?Money $amount = null,
        ?Money $gatewayFee = null,
        string $currency = 'MXN',
        ?DateTimeImmutable $paidAt = null,
    ): PaymentSnapshot {
        $payment = new PaymentSnapshot(
            provider: 'mercadopago',
            providerPaymentId: $providerPaymentId,
            status: $status,
            amount: $amount ?? Money::pesos(7800),
            currency: $currency,
            gatewayFee: $gatewayFee ?? Money::pesos(300),
            externalReference: $externalReference,
            paidAt: $paidAt ?? Time::now(),
            raw: [],
        );
        $this->payments[$providerPaymentId] = $payment;

        return $payment;
    }
}
