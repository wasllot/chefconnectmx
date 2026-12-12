<?php

declare(strict_types=1);

namespace App\Application\UseCases\Identity;

use App\Application\Ports\AccessTokenIssuer;
use App\Application\Ports\AccountRepository;
use App\Application\Ports\Clock;
use App\Application\Ports\EmailLinkRepository;
use App\Application\Ports\EmailLinkType;
use App\Application\Ports\PasswordHasher;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\Result;

/**
 * Cambia la contraseña de la persona con sesión (p. ej. tras abrir el enlace de recuperación). Exige al menos 8 caracteres.
 *
 * Además cierra las demás sesiones (si la contraseña se cambia porque alguien más la conocía, sus tokens dejan de servir) e
 * invalida los enlaces de recuperación pendientes. La sesión desde la que se cambió sigue abierta.
 */
final readonly class UpdatePassword
{
    public function __construct(
        private AccountRepository $accounts,
        private PasswordHasher $hasher,
        private AccessTokenIssuer $tokens,
        private EmailLinkRepository $links,
        private Clock $clock,
    ) {}

    /** @return Result<null> */
    public function execute(UpdatePasswordInput $input): Result
    {
        $account = $this->accounts->findById($input->actor->userId);
        if ($account === null) {
            return Result::fail(ErrorCode::Forbidden, 'Tu sesión venció: abre de nuevo el enlace del correo');
        }

        $strength = CredentialRules::checkPassword($input->newPassword);
        if ($strength->isErr()) {
            return $strength;
        }

        $now = $this->clock->now();
        $this->accounts->updatePassword($account->user->id, $this->hasher->hash($input->newPassword), $now);
        $this->links->invalidatePending($account->user->id, EmailLinkType::ResetPassword, $now);
        $this->tokens->revokeAllExcept($account->user->id, $input->currentAccessToken);

        return Result::ok(null);
    }
}
