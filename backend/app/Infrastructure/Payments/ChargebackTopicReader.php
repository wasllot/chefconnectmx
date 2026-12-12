<?php

declare(strict_types=1);

namespace App\Infrastructure\Payments;

use App\Application\Ports\IncomingWebhook;
use App\Application\Ports\Risk\ChargebackWebhookReader;

/**
 * Reconoce las notificaciones de contracargo de Mercado Pago (y de la pasarela simulada, que usa la misma forma): tema
 * `chargebacks` (formato IPN) o `topic_chargebacks_wh` (formato Webhooks), en la URL (`type`/`topic`) o en el cuerpo (`type`).
 * El id viene en `data.id` (o `id` en el formato viejo). La firma la valida `PaymentWebhookVerifier`.
 *
 * Supuesto a validar con la documentación vigente de Mercado Pago antes de producción (ver docs/API-F5-DINERO.md).
 */
final class ChargebackTopicReader implements ChargebackWebhookReader
{
    /** @var list<string> */
    public const TOPICS = ['chargebacks', 'chargeback', 'topic_chargebacks_wh'];

    public function chargebackIdOf(IncomingWebhook $webhook): ?string
    {
        $body = is_array($webhook->body) ? $webhook->body : [];
        $topic = $webhook->query['type'] ?? $webhook->query['topic'] ?? (is_string($body['type'] ?? null) ? $body['type'] : null);
        if (! in_array($topic, self::TOPICS, true)) {
            return null;
        }

        $id = $webhook->query['data.id'] ?? $webhook->query['data_id'] ?? $webhook->query['id'] ?? null;
        if (($id === null || $id === '') && is_array($body['data'] ?? null)) {
            $fromBody = $body['data']['id'] ?? null;
            $id = is_string($fromBody) || is_int($fromBody) ? (string) $fromBody : null;
        }

        return $id === null || $id === '' ? null : $id;
    }
}
