<?php

declare(strict_types=1);

namespace App\Application\UseCases\Identity;

use App\Application\Ports\AccessTokenIssuer;
use App\Application\Ports\AccountRepository;
use App\Application\Ports\PasswordHasher;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\Result;

/**
 * Inicio de sesión con correo y contraseña. Hace el mismo trabajo exista o no el correo (se verifica contra un hash ficticio)
 * y responde lo mismo en ambos casos, para no revelar qué correos están registrados.
 *
 * Si se exige verificar el correo y la cuenta no lo ha hecho, responde `email_not_verified` y le reenvía el enlace (solo
 * después de comprobar la contraseña: no sirve para mandar correos a cuentas ajenas). Así nadie se queda sin salida si el
 * primer correo no llegó.
 */
final readonly class SignIn
{
    public function __construct(
        private AccountRepository $accounts,
        private PasswordHasher $hasher,
        private AccessTokenIssuer $tokens,
        private EmailLinkIssuer $links,
        private IdentitySettings $settings,
    ) {}

    /** @return Result<AuthSession> */
    public function execute(SignInInput $input): Result
    {
        $account = $this->accounts->findByEmail(CredentialRules::normalizeEmail($input->email));
        $valid = $this->hasher->verify($input->password, $account?->passwordHash);
        if ($account === null || ! $valid) {
            return Result::fail(ErrorCode::InvalidCredentials, 'Credenciales inválidas');
        }

        if ($this->settings->requireEmailVerification && ! $account->isEmailVerified()) {
            $this->links->sendEmailVerification($account->user);

            return Result::fail(ErrorCode::EmailNotVerified, 'Confirma tu correo con el enlace que te enviamos para iniciar sesión');
        }

        return Result::ok(new AuthSession($this->tokens->issue($account->user->id), $account->user));
    }
}
