<?php

declare(strict_types=1);

namespace App\Application\UseCases\Identity;

use App\Application\Ports\AuthLinkNotifier;
use App\Application\Ports\Clock;
use App\Application\Ports\EmailLinkRepository;
use App\Application\Ports\EmailLinkType;
use App\Application\Ports\IdGenerator;
use App\Application\Ports\NewEmailLink;
use App\Application\Ports\Recipient;
use App\Application\Ports\SessionUser;
use App\Application\UseCases\Support\BestEffort;
use App\Domain\Shared\Locale;
use DateInterval;
use Psr\Log\LoggerInterface;

/**
 * Emite y envía los enlaces de un solo uso del correo (verificación de cuenta y recuperación de contraseña).
 *
 * El código es aleatorio criptográfico (32 bytes en base64url); en la base solo se guarda su SHA-256, vence a los
 * `emailLinkTtlMinutes` minutos y emitir uno nuevo invalida los pendientes del mismo tipo. El enlace apunta al front:
 * `{frontendUrl}/auth/callback?code=<código>&next=<ruta>`; el front lo canjea con `POST /auth/email-link/redeem`.
 * El envío es de mejor esfuerzo: un correo caído se registra y no rompe el registro ni la recuperación.
 */
final readonly class EmailLinkIssuer
{
    private const CODE_BYTES = 32;

    public function __construct(
        private EmailLinkRepository $links,
        private AuthLinkNotifier $notifier,
        private IdGenerator $ids,
        private Clock $clock,
        private IdentitySettings $settings,
        private LoggerInterface $logger,
    ) {}

    /** Enlace para confirmar el correo; al canjearlo se entra a la portada en el idioma de la cuenta. */
    public function sendEmailVerification(SessionUser $user): void
    {
        $url = $this->issue($user->id, EmailLinkType::VerifyEmail, '/'.$user->locale->value);
        $to = new Recipient($user->fullName, $user->email, $user->locale);
        BestEffort::run($this->logger, 'verificación de correo', fn () => $this->notifier->sendEmailVerification($to, $url));
    }

    /** Enlace para elegir otra contraseña, en el idioma en que se pidió. */
    public function sendPasswordReset(SessionUser $user, Locale $locale): void
    {
        $url = $this->issue($user->id, EmailLinkType::ResetPassword, '/'.$locale->value.'/reset-password');
        $to = new Recipient($user->fullName, $user->email, $locale);
        BestEffort::run($this->logger, 'recuperación de contraseña', fn () => $this->notifier->sendPasswordReset($to, $url));
    }

    /** SHA-256 (hexadecimal) del código: es lo único que se guarda y lo que se busca al canjear. */
    public static function hashCode(string $code): string
    {
        return hash('sha256', $code);
    }

    private function issue(string $userId, EmailLinkType $type, string $next): string
    {
        $now = $this->clock->now();
        $code = self::generateCode();

        $this->links->invalidatePending($userId, $type, $now);
        $this->links->create(new NewEmailLink(
            id: $this->ids->uuid(),
            userId: $userId,
            type: $type,
            tokenHash: self::hashCode($code),
            expiresAt: $now->add(new DateInterval('PT'.max(1, $this->settings->emailLinkTtlMinutes).'M')),
            createdAt: $now,
        ));

        return $this->settings->frontendUrl.'/auth/callback?code='.rawurlencode($code).'&next='.rawurlencode($next);
    }

    /** 32 bytes aleatorios criptográficos en base64url sin relleno (43 caracteres). */
    private static function generateCode(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(self::CODE_BYTES)), '+/', '-_'), '=');
    }
}
