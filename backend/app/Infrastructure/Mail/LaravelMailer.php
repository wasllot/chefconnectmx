<?php

declare(strict_types=1);

namespace App\Infrastructure\Mail;

use App\Application\Ports\EmailMessage;
use App\Application\Ports\Mailer;

/**
 * Envío de correo con el sistema de correo de Laravel a través de la **bandeja de salida** (M-07): `send()` guarda el correo en
 * `email_deliveries` con su tipo (el aviso que lo originó) y despacha el trabajo `DeliverEmail`, que lo entrega con reintentos y
 * espera exponencial. Así un SMTP lento o caído no frena ni rompe la petición, y el estado de cada correo se puede consultar y
 * reenviar desde «Correos» (`EmailDeliveryStore`). Con `QUEUE_CONNECTION=sync` (pruebas) se entrega en el momento.
 *
 * El transporte lo decide `MAIL_MAILER`: `smtp` en producción, `outbox` en desarrollo (tabla `outbox_messages`), `array` en pruebas.
 */
final class LaravelMailer implements Mailer
{
    public function __construct(private readonly EmailDeliveryStore $deliveries) {}

    public function send(EmailMessage $message): void
    {
        $this->deliveries->enqueue($message, EmailKind::fromCallStack());
    }
}
