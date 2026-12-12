<?php

declare(strict_types=1);

namespace App\Application\Ports\Risk;

use App\Application\Ports\IncomingWebhook;

/**
 * Reconoce las notificaciones de contracargo de la pasarela (tema `chargebacks` / `topic_chargebacks_wh` de Mercado Pago) y
 * extrae el id del contracargo. La firma la sigue validando `PaymentWebhookVerifier`.
 */
interface ChargebackWebhookReader
{
    /** Id del contracargo, o `null` si la notificación no es de contracargos. */
    public function chargebackIdOf(IncomingWebhook $webhook): ?string;
}
