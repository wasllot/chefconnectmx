<?php

declare(strict_types=1);

namespace App\Infrastructure\Payments;

use App\Application\Errors\PaymentGatewayError;
use App\Application\Ports\Clock;
use App\Application\Ports\Risk\ChargebackGateway;
use App\Domain\Risk\ChargebackSnapshot;
use App\Domain\Shared\Money;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Container\Attributes\Config;
use Illuminate\Http\Client\Factory as HttpFactory;
use Throwable;

/**
 * Consulta de contracargos a Mercado Pago (`GET /v1/chargebacks/{id}`). Sin credenciales reales en desarrollo: se probó con dobles.
 * Campos que se usan (validar contra la documentación vigente antes de producción): `id`, `payments` (ids de pago), `amount`,
 * `currency`, `documentation_status`, `date_documentation_deadline`, `date_created` y, si viene, `reason`.
 */
final class MercadoPagoChargebackGateway implements ChargebackGateway
{
    private const TIMEOUT_SECONDS = 10;

    public function __construct(
        private readonly HttpFactory $http,
        private readonly Clock $clock,
        #[Config('chefconnect.payments.mercadopago.access_token')]
        private readonly ?string $accessToken,
    ) {}

    public function getChargeback(string $providerChargebackId): ChargebackSnapshot
    {
        if ($this->accessToken === null || $this->accessToken === '') {
            throw new PaymentGatewayError('No se pudo consultar el contracargo: falta MERCADOPAGO_ACCESS_TOKEN');
        }
        try {
            $response = $this->http->withToken($this->accessToken)->acceptJson()->timeout(self::TIMEOUT_SECONDS)
                ->get(MercadoPagoGateway::API_URL.'/v1/chargebacks/'.rawurlencode($providerChargebackId));
        } catch (Throwable $error) {
            throw new PaymentGatewayError("No se pudo consultar el contracargo en Mercado Pago: {$error->getMessage()}", $error);
        }
        if (! $response->successful()) {
            throw new PaymentGatewayError("Mercado Pago respondió {$response->status()} al consultar el contracargo");
        }
        $data = $response->json();
        if (! is_array($data)) {
            throw new PaymentGatewayError('Mercado Pago devolvió una respuesta que no es JSON al consultar el contracargo');
        }

        /** @var array<string, mixed> $data */
        return self::toSnapshot($data, $this->clock->now());
    }

    /**
     * Respuesta de la API → nuestro modelo. Pública para probarla sin red. Una respuesta incompleta se rechaza.
     *
     * @param  array<string, mixed>  $raw
     * @param  DateTimeImmutable  $receivedAt  Fecha de apertura si la pasarela no informa `date_created`.
     *
     * @throws PaymentGatewayError
     */
    public static function toSnapshot(array $raw, DateTimeImmutable $receivedAt): ChargebackSnapshot
    {
        $id = $raw['id'] ?? null;
        $amount = $raw['amount'] ?? null;
        $payments = $raw['payments'] ?? null;
        if ((! is_string($id) && ! is_int($id)) || (! is_int($amount) && ! is_float($amount)) || ! is_array($payments)) {
            throw new PaymentGatewayError('Respuesta de contracargo de Mercado Pago incompleta');
        }
        $paymentIds = [];
        foreach ($payments as $payment) {
            $paymentId = is_array($payment) ? ($payment['id'] ?? null) : $payment;
            if (is_string($paymentId) || is_int($paymentId)) {
                $paymentIds[] = (string) $paymentId;
            }
        }

        $currency = $raw['currency'] ?? null;
        $status = $raw['documentation_status'] ?? null;
        $reason = $raw['reason'] ?? null;

        return new ChargebackSnapshot(
            provider: 'mercadopago',
            providerChargebackId: (string) $id,
            providerPaymentIds: $paymentIds,
            amount: Money::pesos($amount),
            currency: is_string($currency) ? $currency : 'MXN',
            providerStatus: is_string($status) ? $status : null,
            reason: is_string($reason) ? $reason : null,
            documentationDeadline: self::date($raw['date_documentation_deadline'] ?? null),
            createdAt: self::date($raw['date_created'] ?? null) ?? $receivedAt,
            raw: $raw,
        );
    }

    private static function date(mixed $value): ?DateTimeImmutable
    {
        if (! is_string($value) || $value === '') {
            return null;
        }
        try {
            return (new DateTimeImmutable($value))->setTimezone(new DateTimeZone('UTC'));
        } catch (Throwable) {
            return null;
        }
    }
}
