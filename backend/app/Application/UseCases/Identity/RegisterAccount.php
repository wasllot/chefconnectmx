<?php

declare(strict_types=1);

namespace App\Application\UseCases\Identity;

use App\Application\Ports\AccessTokenIssuer;
use App\Application\Ports\AccountRepository;
use App\Application\Ports\Clock;
use App\Application\Ports\IdGenerator;
use App\Application\Ports\NewAccount;
use App\Application\Ports\PasswordHasher;
use App\Application\Ports\SessionUser;
use App\Application\UserRole;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\Result;
use App\Domain\Shared\Text;

/**
 * Registro de una cuenta (siempre como comensal: aliados y administradores los asigna el equipo). Guarda la versión de los T&C
 * y del Aviso de Privacidad aceptados y cuándo (RF-21). Si se exige verificar el correo manda el enlace y no abre sesión;
 * si no, abre la sesión de una vez (`signUp` de la identidad local y de Supabase).
 */
final readonly class RegisterAccount
{
    public function __construct(
        private AccountRepository $accounts,
        private PasswordHasher $hasher,
        private AccessTokenIssuer $tokens,
        private EmailLinkIssuer $links,
        private IdGenerator $ids,
        private Clock $clock,
        private IdentitySettings $settings,
    ) {}

    /** @return Result<Registration> */
    public function execute(RegisterAccountInput $input): Result
    {
        $password = CredentialRules::checkPassword($input->password);
        if ($password->isErr()) {
            return $password;
        }

        $email = CredentialRules::normalizeEmail($input->email);
        if ($this->accounts->findByEmail($email) !== null) {
            return Result::fail(ErrorCode::EmailAlreadyRegistered, 'El correo ya está registrado');
        }

        $now = $this->clock->now();
        $user = new SessionUser(
            id: $this->ids->uuid(),
            role: UserRole::Diner,
            fullName: Text::trim($input->fullName),
            email: $email,
            phone: Text::trim($input->phone),
            locale: $input->locale,
        );
        $created = $this->accounts->create(new NewAccount(
            id: $user->id,
            role: $user->role,
            fullName: $user->fullName,
            email: $user->email,
            phone: $user->phone,
            passwordHash: $this->hasher->hash($input->password),
            locale: $user->locale,
            termsVersion: $this->settings->termsVersion,
            termsAcceptedAt: $now,
            privacyVersion: $this->settings->privacyVersion,
            privacyAcceptedAt: $now,
            createdAt: $now,
        ));
        if (! $created) {
            return Result::fail(ErrorCode::EmailAlreadyRegistered, 'El correo ya está registrado');
        }

        if ($this->settings->requireEmailVerification) {
            $this->links->sendEmailVerification($user);

            return Result::ok(new Registration(needsEmailVerification: true, session: null));
        }

        return Result::ok(new Registration(
            needsEmailVerification: false,
            session: new AuthSession($this->tokens->issue($user->id), $user),
        ));
    }
}
