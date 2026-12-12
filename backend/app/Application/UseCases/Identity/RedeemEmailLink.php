<?php

declare(strict_types=1);

namespace App\Application\UseCases\Identity;

use App\Application\Ports\AccessTokenIssuer;
use App\Application\Ports\AccountRepository;
use App\Application\Ports\Clock;
use App\Application\Ports\EmailLinkRepository;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\Result;
use App\Domain\Shared\Text;

/**
 * Canjea el código de un enlace del correo (verificación de cuenta o recuperación de contraseña) y abre la sesión
 * (`completeEmailLink` del TS). Cada enlace sirve una sola vez; uno vencido, usado, manipulado o inventado responde
 * `invalid_credentials`. Abrir cualquiera de los dos enlaces demuestra que la persona controla el buzón, así que también
 * deja el correo verificado.
 */
final readonly class RedeemEmailLink
{
    public function __construct(
        private EmailLinkRepository $links,
        private AccountRepository $accounts,
        private AccessTokenIssuer $tokens,
        private Clock $clock,
    ) {}

    /** @return Result<AuthSession> */
    public function execute(RedeemEmailLinkInput $input): Result
    {
        $code = Text::trim($input->code);
        if ($code === '') {
            return self::invalid();
        }

        $now = $this->clock->now();
        $link = $this->links->consume(EmailLinkIssuer::hashCode($code), $now);
        if ($link === null) {
            return self::invalid();
        }
        // Un enlace canjeado deja sin efecto los demás pendientes del mismo tipo.
        $this->links->invalidatePending($link->userId, $link->type, $now);

        $account = $this->accounts->findById($link->userId);
        if ($account === null) {
            return self::invalid();
        }
        if (! $account->isEmailVerified()) {
            $this->accounts->markEmailVerified($account->user->id, $now);
        }

        return Result::ok(new AuthSession($this->tokens->issue($account->user->id), $account->user));
    }

    /** @return Result<never> */
    private static function invalid(): Result
    {
        return Result::fail(ErrorCode::InvalidCredentials, 'El enlace no es válido o ya venció');
    }
}
