<?php

declare(strict_types=1);

namespace App\Infrastructure\Payments;

use App\Application\Errors\PaymentGatewayError;
use App\Application\Ports\Checkout;
use App\Application\Ports\CheckoutRequest;
use App\Application\Ports\Clock;
use App\Application\Ports\PaymentGateway;
use App\Domain\Payment\PaymentSnapshot;
use App\Domain\Payment\PaymentStatus;
use App\Domain\Shared\Money;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Illuminate\Container\Attributes\Config;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Response;
use Throwable;

/**
 * Mercado Pago Checkout Pro (equivale a `mercado-pago-gateway.ts`): el comensal paga en la página de la pasarela; aquí no se
 * tocan datos de tarjeta. Habla con la API REST de Mercado Pago con el cliente HTTP de Laravel (el SDK de Node no tiene
 * equivalente oficial mantenido en PHP que valga la dependencia).
 *
 * Cualquier fallo de red, de credenciales o una respuesta inesperada se lanza como `PaymentGatewayError` (el caso de uso lo
 * traduce a `payment_gateway_failure`). Los mensajes nunca incluyen el token.
 */
final class MercadoPagoGateway implements PaymentGateway
{
    public const API_URL = 'https://api.mercadopago.com';

    /** Igual que el `timeout: 10_000` del SDK. */
    private const TIMEOUT_SECONDS = 10;

    public function __construct(
        private readonly HttpFactory $http,
        private readonly Clock $clock,
        #[Config('chefconnect.payments.mercadopago.access_token')]
        private readonly ?string $accessToken,
    ) {}

    public function createCheckout(CheckoutRequest $request): Checkout
    {
        $body = [
            'items' => [[
                'id' => $request->folio,
                'title' => $request->title,
                'quantity' => 1,
                'unit_price' => $request->total->toPesos(),
                'currency_id' => 'MXN',
            ]],
            // El folio viaja como referencia externa: así se reconcilia el pago con la reserva.
            'external_reference' => $request->folio,
            'payer' => ['email' => $request->payerEmail],
            'notification_url' => $request->notificationUrl,
            'back_urls' => $request->backUrls,
            'auto_return' => 'approved',
            'expires' => true,
            'expiration_date_from' => self::iso($this->clock->now()),
            'expiration_date_to' => self::iso($request->expiresAt),
        ];
        // Misma llave → mismo enlace: reintentar la aceptación no crea cobros duplicados.
        $idempotencyKey = 'preference-'.$request->folio.'-'.self::millis($request->expiresAt);

        $data = $this->call('crear el enlace de pago', 'post', '/checkout/preferences', $body, $idempotencyKey);

        $url = $data['init_point'] ?? null;
        $id = $data['id'] ?? null;
        if (! is_string($url) || $url === '' || (! is_string($id) && ! is_int($id)) || (string) $id === '') {
            throw new PaymentGatewayError('Mercado Pago no devolvió el enlace de pago');
        }

        return new Checkout($url, (string) $id);
    }

    public function getPayment(string $providerPaymentId): PaymentSnapshot
    {
        $raw = $this->call('consultar el pago', 'get', '/v1/payments/'.rawurlencode($providerPaymentId));

        return self::toSnapshot($raw);
    }

    public function refund(string $providerPaymentId, Money $amount, string $idempotencyKey): string
    {
        $data = $this->call(
            'reembolsar el pago',
            'post',
            '/v1/payments/'.rawurlencode($providerPaymentId).'/refunds',
            ['amount' => $amount->toPesos()],
            $idempotencyKey,
        );

        $id = $data['id'] ?? null;
        if ((! is_string($id) && ! is_int($id)) || (string) $id === '') {
            throw new PaymentGatewayError('Mercado Pago no confirmó el reembolso');
        }

        return (string) $id;
    }

    /** Estados de Mercado Pago → vocabulario propio. Todo lo que aún no es definitivo cuenta como pendiente. */
    public static function mapStatus(?string $status): PaymentStatus
    {
        return match ($status) {
            'approved' => PaymentStatus::Approved,
            'rejected' => PaymentStatus::Rejected,
            'cancelled' => PaymentStatus::Cancelled,
            'refunded' => PaymentStatus::Refunded,
            'charged_back' => PaymentStatus::ChargedBack,
            default => PaymentStatus::Pending, // pending, authorized, in_process, in_mediation…
        };
    }

    /**
     * Convierte la respuesta de la API de pagos a nuestro modelo (`toPaymentSnapshot` del TS). Pública para probarla sin red.
     * Una respuesta incompleta se rechaza en vez de adivinar.
     *
     * @param  array<string, mixed>  $raw
     *
     * @throws PaymentGatewayError
     */
    public static function toSnapshot(array $raw): PaymentSnapshot
    {
        $id = $raw['id'] ?? null;
        $reference = $raw['external_reference'] ?? null;
        $amount = $raw['transaction_amount'] ?? null;
        if ((! is_int($id) && ! is_string($id)) || ! is_string($reference) || (! is_int($amount) && ! is_float($amount))) {
            throw new PaymentGatewayError('Respuesta de pago de Mercado Pago incompleta');
        }

        // Solo cuenta la comisión que cobra la pasarela al comercio (collector), no la de terceros.
        $feeCents = 0;
        $fees = $raw['fee_details'] ?? [];
        foreach (is_array($fees) ? $fees : [] as $fee) {
            if (! is_array($fee) || ($fee['fee_payer'] ?? null) !== 'collector') {
                continue;
            }
            $feeAmount = $fee['amount'] ?? 0;
            // Cada comisión se convierte a centavos por separado: sumar flotantes acumularía error.
            $feeCents += (is_int($feeAmount) || is_float($feeAmount)) ? Money::pesos($feeAmount)->cents : 0;
        }

        $status = $raw['status'] ?? null;
        $currency = $raw['currency_id'] ?? null;
        $approvedAt = $raw['date_approved'] ?? null;

        return new PaymentSnapshot(
            provider: 'mercadopago',
            providerPaymentId: (string) $id,
            status: self::mapStatus(is_string($status) ? $status : null),
            amount: Money::pesos($amount),
            currency: is_string($currency) ? $currency : 'MXN',
            gatewayFee: Money::fromCents($feeCents),
            externalReference: $reference,
            paidAt: is_string($approvedAt) && $approvedAt !== '' ? self::parseDate($approvedAt) : null,
            raw: $raw,
        );
    }

    /**
     * Llama a la API y devuelve el cuerpo JSON. Todo fallo técnico sale como `PaymentGatewayError`.
     *
     * @param  'get'|'post'  $method
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function call(string $operation, string $method, string $path, array $body = [], ?string $idempotencyKey = null): array
    {
        if ($this->accessToken === null || $this->accessToken === '') {
            throw new PaymentGatewayError("No se pudo {$operation}: falta MERCADOPAGO_ACCESS_TOKEN");
        }

        $request = $this->http
            ->withToken($this->accessToken)
            ->acceptJson()
            ->timeout(self::TIMEOUT_SECONDS);
        if ($idempotencyKey !== null) {
            $request = $request->withHeaders(['X-Idempotency-Key' => $idempotencyKey]);
        }

        try {
            /** @var Response $response */
            $response = $method === 'post'
                ? $request->asJson()->post(self::API_URL.$path, $body)
                : $request->get(self::API_URL.$path);
        } catch (Throwable $error) {
            throw new PaymentGatewayError("No se pudo {$operation} en Mercado Pago: {$error->getMessage()}", $error);
        }

        if (! $response->successful()) {
            throw new PaymentGatewayError("Mercado Pago respondió {$response->status()} al {$operation}");
        }

        $data = $response->json();
        if (! is_array($data)) {
            throw new PaymentGatewayError("Mercado Pago devolvió una respuesta que no es JSON al {$operation}");
        }

        /** @var array<string, mixed> $data */
        return $data;
    }

    /** Fecha como la serializa JavaScript (`toISOString`): UTC con milisegundos y `Z`. */
    private static function iso(DateTimeInterface $date): string
    {
        return DateTimeImmutable::createFromInterface($date)->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z');
    }

    /** Milisegundos desde la época Unix (`Date.getTime()`). */
    private static function millis(DateTimeInterface $date): int
    {
        return (int) $date->format('U') * 1000 + intdiv((int) $date->format('u'), 1000);
    }

    private static function parseDate(string $value): DateTimeImmutable
    {
        try {
            return (new DateTimeImmutable($value))->setTimezone(new DateTimeZone('UTC'));
        } catch (Throwable $error) {
            throw new PaymentGatewayError("Fecha de pago de Mercado Pago inválida: {$value}", $error);
        }
    }
}
