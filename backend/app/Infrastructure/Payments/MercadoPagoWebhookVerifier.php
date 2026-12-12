<?php

declare(strict_types=1);

namespace App\Infrastructure\Payments;

use App\Application\Ports\IncomingWebhook;
use App\Application\Ports\PaymentWebhookVerifier;
use Illuminate\Container\Attributes\Config;

/**
 * Valida la firma de las notificaciones de Mercado Pago (equivale a `mercado-pago-webhook-verifier.ts`).
 *
 * El encabezado `x-signature` trae `ts=<marca de tiempo>,v1=<firma>`. La firma es un HMAC-SHA256 en hexadecimal del texto
 * `id:<data.id>;request-id:<x-request-id>;ts:<ts>;` con el secreto del webhook (los fragmentos cuyo valor no llegó se omiten).
 * El `data.id` se toma de la URL, en minúsculas.
 *
 * Si Mercado Pago cambia el esquema de firma, este es el único archivo a ajustar: la especificación pide validarlo contra la
 * documentación vigente antes de producción.
 *
 * No hay verificación de antigüedad (como en el TS): las notificaciones se reintentan durante días y reprocesarlas es inocuo
 * porque el estado real del pago siempre se consulta a la API y cada evento se aplica una vez.
 *
 * Sin secreto configurado ninguna notificación es auténtica.
 */
final class MercadoPagoWebhookVerifier implements PaymentWebhookVerifier
{
    public function __construct(
        #[Config('chefconnect.payments.mercadopago.webhook_secret')]
        private readonly ?string $secret,
    ) {}

    public function isAuthentic(IncomingWebhook $webhook): bool
    {
        if ($this->secret === null || $this->secret === '') {
            return false;
        }

        $signature = $webhook->headers['x-signature'] ?? '';
        if ($signature === '') {
            return false;
        }

        $parts = [];
        foreach (explode(',', $signature) as $part) {
            $pieces = explode('=', trim($part));
            $key = array_shift($pieces);
            $parts[$key] = implode('=', $pieces);
        }
        $ts = $parts['ts'] ?? '';
        $received = $parts['v1'] ?? '';
        if ($ts === '' || $received === '') {
            return false;
        }

        $dataId = $this->dataIdOf($webhook);
        $requestId = $webhook->headers['x-request-id'] ?? '';
        $manifest = ($dataId !== null && $dataId !== '' ? 'id:'.strtolower($dataId).';' : '')
            .($requestId !== '' ? "request-id:{$requestId};" : '')
            ."ts:{$ts};";

        // Comparación en tiempo constante (hash_equals también descarta longitudes distintas).
        return hash_equals(hash_hmac('sha256', $manifest, $this->secret), $received);
    }

    public function paymentIdOf(IncomingWebhook $webhook): ?string
    {
        $body = self::parseBody($webhook->body);
        $type = $webhook->query['type'] ?? $webhook->query['topic'] ?? $body['type'] ?? null;
        if ($type !== 'payment') {
            return null;
        }

        return $this->dataIdOf($webhook);
    }

    /** Para pruebas y para generar firmas de ejemplo con el mismo algoritmo (`signMercadoPagoWebhook` del TS). */
    public static function sign(string $secret, string $dataId, string $requestId, string $ts): string
    {
        return hash_hmac('sha256', 'id:'.strtolower($dataId).";request-id:{$requestId};ts:{$ts};", $secret);
    }

    /**
     * El id del recurso notificado: de la URL (`data.id`, o `id` en el formato viejo) y si no, del cuerpo.
     *
     * PHP convierte los puntos de los nombres de parámetros de la URL en guiones bajos (`data.id` → `data_id`) cuando se leen
     * con `$request->query()`; quien arme el `IncomingWebhook` debería conservar el nombre original, pero por si acaso también
     * se acepta `data_id` (la firma se valida contra el mismo id que se devuelve, así que no abre ningún hueco).
     */
    private function dataIdOf(IncomingWebhook $webhook): ?string
    {
        $fromQuery = $webhook->query['data.id'] ?? $webhook->query['data_id'] ?? $webhook->query['id'] ?? null;
        if ($fromQuery !== null && $fromQuery !== '') {
            return $fromQuery;
        }

        return self::parseBody($webhook->body)['dataId'] ?? null;
    }

    /**
     * Lee el cuerpo con las mismas reglas que el esquema zod del TS: un objeto cuyo `type`/`action` (si vienen) son texto y cuyo
     * `data.id` (si viene) es texto o número. Si el cuerpo no cumple, se ignora por completo (`null`).
     *
     * @return array{type: ?string, dataId: ?string}|null
     */
    private static function parseBody(mixed $body): ?array
    {
        if (! is_array($body) || ($body !== [] && array_is_list($body))) {
            return null;
        }
        foreach (['type', 'action'] as $key) {
            if (array_key_exists($key, $body) && ! is_string($body[$key])) {
                return null;
            }
        }

        $dataId = null;
        if (array_key_exists('data', $body)) {
            $data = $body['data'];
            if (! is_array($data) || ($data !== [] && array_is_list($data))) {
                return null;
            }
            if (array_key_exists('id', $data)) {
                $id = $data['id'];
                if (! is_string($id) && ! is_int($id) && ! is_float($id)) {
                    return null;
                }
                $dataId = (string) $id;
            }
        }

        /** @var ?string $type */
        $type = $body['type'] ?? null;

        return ['type' => $type, 'dataId' => $dataId];
    }
}
