<?php

declare(strict_types=1);

namespace Tests\Integration\Identity;

use App\Application\Actor;
use App\Application\Ports\AuthLinkNotifier;
use App\Application\UseCases\Identity\AuthSession;
use App\Application\UseCases\Identity\RedeemEmailLink;
use App\Application\UseCases\Identity\RedeemEmailLinkInput;
use App\Application\UseCases\Identity\RegisterAccount;
use App\Application\UseCases\Identity\RegisterAccountInput;
use App\Application\UseCases\Identity\Registration;
use App\Application\UseCases\Identity\RequestPasswordReset;
use App\Application\UseCases\Identity\RequestPasswordResetInput;
use App\Application\UseCases\Identity\SignIn;
use App\Application\UseCases\Identity\SignInInput;
use App\Application\UserRole;
use App\Domain\Shared\Locale;
use App\Domain\Shared\Result;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\IntegrationTestCase;

/**
 * Base de las pruebas de cuentas (casos de uso contra MySQL real, Sanctum y el `Hash` de Laravel). Solo se simula el correo
 * (`RecordingAuthLinkNotifier`). Los enlaces apuntan a `https://app.test` y, por defecto, no se exige verificar el correo.
 */
abstract class IdentityTestCase extends IntegrationTestCase
{
    protected RecordingAuthLinkNotifier $notifier;

    protected function setUp(): void
    {
        parent::setUp();

        $this->notifier = new RecordingAuthLinkNotifier;
        $this->app->instance(AuthLinkNotifier::class, $this->notifier);
        config([
            'chefconnect.frontend_url' => 'https://app.test',
            'chefconnect.terms_version' => 'terms-1',
            'chefconnect.privacy_version' => 'privacy-1',
            'chefconnect.auth.require_email_verification' => false,
            'chefconnect.auth.email_link_ttl_minutes' => 60,
        ]);
    }

    protected function requireEmailVerification(): void
    {
        config(['chefconnect.auth.require_email_verification' => true]);
    }

    /** @param  array<string, string>  $overrides */
    protected function signUpInput(array $overrides = []): RegisterAccountInput
    {
        $data = $overrides + [
            'fullName' => 'Valeria Moreno',
            'email' => 'valeria@example.test',
            'phone' => '+52 322 111 2222',
            'password' => 'una-clave-segura',
            'locale' => 'es',
        ];

        return new RegisterAccountInput($data['fullName'], $data['email'], $data['phone'], $data['password'], Locale::from($data['locale']));
    }

    /**
     * @param  array<string, string>  $overrides
     * @return Result<Registration>
     */
    protected function signUp(array $overrides = []): Result
    {
        return $this->app->make(RegisterAccount::class)->execute($this->signUpInput($overrides));
    }

    /** Registra a Valeria (sin verificación obligatoria) y devuelve su sesión. */
    protected function registerValeria(): AuthSession
    {
        $session = $this->signUp()->unwrap()->session;
        $this->assertNotNull($session);

        return $session;
    }

    /** @return Result<AuthSession> */
    protected function signIn(string $email, string $password): Result
    {
        return $this->app->make(SignIn::class)->execute(new SignInInput($email, $password));
    }

    protected function requestReset(string $email, Locale $locale = Locale::Es): void
    {
        $this->app->make(RequestPasswordReset::class)->execute(new RequestPasswordResetInput($email, $locale));
    }

    /** @return Result<AuthSession> */
    protected function redeem(string $code): Result
    {
        return $this->app->make(RedeemEmailLink::class)->execute(new RedeemEmailLinkInput($code));
    }

    /** ¿De quién es este token (si sigue vigente)? */
    protected function tokenOwner(string $token): ?string
    {
        $found = PersonalAccessToken::findToken($token);

        return $found === null ? null : (string) $found->tokenable_id;
    }

    protected function diner(string $userId): Actor
    {
        return new Actor($userId, UserRole::Diner);
    }
}
