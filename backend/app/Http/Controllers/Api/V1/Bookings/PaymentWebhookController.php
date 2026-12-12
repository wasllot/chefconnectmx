<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Bookings;

use App\Application\Errors\PaymentGatewayError;
use App\Application\Ports\IncomingWebhook;
use App\Application\UseCases\Bookings\ProcessPaymentWebhook;
use App\Application\UseCases\Bookings\WebhookOutcome;
use App\Application\UseCases\Disputes\ChargebackOutcome;
use App\Application\UseCases\Disputes\ProcessChargebackWebhook;
use App\Domain\Shared\ErrorCode;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Psr\Log\LoggerInterface;

/**
 * `POST /webhooks/mercadopago` (RF-10). Sin sesión y sin límite de uso: la autenticidad la decide la firma
 * (`ProcessPaymentWebhook`). Respuestas:
 *
 * - `200 { data: { outcome } }` cuando la notificación se procesó o se descartó de forma segura (`confirmed`, `ignored`,
 *   `duplicate`, `flagged`, `unknown_booking`): la pasarela no debe reintentar.
 * - `401 invalid_webhook_signature` si la firma no es válida.
 * - `502 payment_gateway_failure` si no se pudo consultar el pago a la pasarela, y `500` ante cualquier otro fallo nuestro: en
 *   ambos casos Mercado Pago reintenta la notificación más tarde.
 */
final class PaymentWebhookController extends Controller
{
    public function __invoke(
        Request $request,
        ProcessPaymentWebhook $process,
        LoggerInterface $logger,
        ProcessChargebackWebhook $processChargeback,
    ): JsonResponse {
        $webhook = self::incomingWebhook($request);
        // Contracargos (M-04): mismo endpoint y misma firma; outcome `opened`, `updated`, `duplicate`, `unmatched` o `ignored`.
        if ($processChargeback->handles($webhook)) {
            try {
                return ApiResponse::result(
                    $processChargeback->execute($webhook),
                    static fn (ChargebackOutcome $outcome): array => ['outcome' => $outcome->value],
                );
            } catch (PaymentGatewayError $error) {
                $logger->error('Fallo al procesar el webhook de contracargo', ['error' => $error->getMessage()]);

                return ApiResponse::failure(ErrorCode::PaymentGatewayFailure, 'No se pudo consultar el contracargo; reintenta la notificación');
            }
        }

        try {
            $result = $process->execute($webhook);
        } catch (PaymentGatewayError $error) {
            $logger->error('Fallo al procesar el webhook de pago', ['error' => $error->getMessage()]);

            return ApiResponse::failure(ErrorCode::PaymentGatewayFailure, 'No se pudo consultar el pago; reintenta la notificación');
        }

        return ApiResponse::result($result, static fn (WebhookOutcome $outcome): array => ['outcome' => $outcome->value]);
    }

    /** `GET /webhooks/mercadopago`: comprobación de que la URL responde (como el endpoint del TS). */
    public function ping(): JsonResponse
    {
        return ApiResponse::data(['status' => 'ok']);
    }

    /**
     * La notificación tal como llegó: encabezados en minúsculas (si se repiten, unidos con `, ` como `Headers` de fetch), la
     * query **cruda** (PHP convertiría `data.id` en `data_id`; aquí se conserva el nombre original) y el cuerpo JSON decodificado
     * (`null` si no era JSON: las notificaciones sin cuerpo son válidas, el id viaja en la URL).
     */
    private static function incomingWebhook(Request $request): IncomingWebhook
    {
        $headers = [];
        foreach ($request->headers->all() as $name => $values) {
            $headers[strtolower((string) $name)] = implode(', ', array_map(static fn (?string $v): string => (string) $v, $values));
        }

        $rawQuery = $request->server->get('QUERY_STRING');
        $query = [];
        foreach (explode('&', is_string($rawQuery) ? $rawQuery : (string) $request->getQueryString()) as $pair) {
            if ($pair === '') {
                continue;
            }
            [$name, $value] = array_pad(explode('=', $pair, 2), 2, '');
            $name = urldecode($name);
            if ($name !== '') {
                // Como `Object.fromEntries(searchParams)` del TS: `+` es espacio y, si una clave se repite, gana la última.
                $query[$name] = urldecode($value);
            }
        }

        $content = $request->getContent();
        $body = $content === '' ? null : json_decode($content, true);

        return new IncomingWebhook($headers, $query, $body);
    }
}
