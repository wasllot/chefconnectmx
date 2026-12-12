<?php

declare(strict_types=1);

namespace Tests\Integration\Bookings;

use App\Application\Ports\Checkout;
use App\Application\Ports\CheckoutRequest;
use App\Application\Ports\PaymentGateway;
use App\Domain\Payment\PaymentSnapshot;
use App\Domain\Shared\Money;
use Closure;
use Tests\Support\Fakes\FakeGateway;

/**
 * Pasarela que delega en `FakeGateway` pero, la primera vez que se le llama, ejecuta antes un gancho. Sirve para reproducir en
 * un solo proceso de PHP el entrelazado de dos peticiones simultáneas (lo que en el TS hacía `Promise.all`): la otra petición
 * corre completa justo en el momento en que esta espera a la pasarela, es decir, después de sus revisiones previas y antes de
 * su transacción.
 */
final class InterleavingGateway implements PaymentGateway
{
    /** @var (Closure(): void)|null */
    private ?Closure $beforeNextCall = null;

    public function __construct(private readonly FakeGateway $inner) {}

    /** @param  Closure(): void  $hook */
    public function beforeNextCall(Closure $hook): void
    {
        $this->beforeNextCall = $hook;
    }

    public function createCheckout(CheckoutRequest $request): Checkout
    {
        $this->runHook();

        return $this->inner->createCheckout($request);
    }

    public function getPayment(string $providerPaymentId): PaymentSnapshot
    {
        $this->runHook();

        return $this->inner->getPayment($providerPaymentId);
    }

    public function refund(string $providerPaymentId, Money $amount, string $idempotencyKey): string
    {
        $this->runHook();

        return $this->inner->refund($providerPaymentId, $amount, $idempotencyKey);
    }

    private function runHook(): void
    {
        $hook = $this->beforeNextCall;
        $this->beforeNextCall = null;
        if ($hook !== null) {
            $hook();
        }
    }
}
