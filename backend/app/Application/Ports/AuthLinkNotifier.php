<?php

declare(strict_types=1);

namespace App\Application\Ports;

/**
 * Correos con enlaces de un solo uso de la cuenta: verificar el correo y restablecer la contraseña. El enlace (con el código) lo
 * arma quien llama; este puerto solo lo entrega en el idioma del destinatario.
 */
interface AuthLinkNotifier
{
    public function sendEmailVerification(Recipient $to, string $url): void;

    public function sendPasswordReset(Recipient $to, string $url): void;
}
