<?php

declare(strict_types=1);

namespace App\Application\Ports;

use Throwable;

/** Envío de correo (SMTP ya contratado o un servicio transaccional). */
interface Mailer
{
    /**
     * @throws Throwable si el envío falla (quien notifica lo hace en modo "mejor esfuerzo")
     */
    public function send(EmailMessage $message): void;
}
