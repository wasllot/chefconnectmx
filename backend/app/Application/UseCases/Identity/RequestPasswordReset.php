<?php

declare(strict_types=1);

namespace App\Application\UseCases\Identity;

use App\Application\Ports\AccountRepository;

/**
 * Pide el enlace para restablecer la contraseña. Nunca revela si el correo tiene cuenta: no devuelve nada, y si no existe
 * simplemente no se envía correo. El enlace abre sesión y lleva a `/<idioma>/reset-password`.
 */
final readonly class RequestPasswordReset
{
    public function __construct(
        private AccountRepository $accounts,
        private EmailLinkIssuer $links,
    ) {}

    public function execute(RequestPasswordResetInput $input): void
    {
        $account = $this->accounts->findByEmail(CredentialRules::normalizeEmail($input->email));
        if ($account === null) {
            return;
        }

        $this->links->sendPasswordReset($account->user, $input->locale);
    }
}
