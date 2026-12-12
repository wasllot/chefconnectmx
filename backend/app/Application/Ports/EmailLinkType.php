<?php

declare(strict_types=1);

namespace App\Application\Ports;

/** Para qué sirve un enlace de un solo uso del correo (columna `email_links.type`). */
enum EmailLinkType: string
{
    case VerifyEmail = 'verify_email';
    case ResetPassword = 'reset_password';
}
