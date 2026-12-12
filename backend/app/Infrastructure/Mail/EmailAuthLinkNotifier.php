<?php

declare(strict_types=1);

namespace App\Infrastructure\Mail;

use App\Application\Ports\AuthLinkNotifier;
use App\Application\Ports\Mailer;
use App\Application\Ports\Recipient;
use App\Domain\Shared\Locale;
use Illuminate\Container\Attributes\Config;

/**
 * Correos con enlaces de un solo uso de la cuenta (verificar el correo y restablecer la contraseña), en el idioma del
 * destinatario. El de recuperación es el `passwordResetLink` del TS; el de verificación sigue el mismo tono. El enlace lo arma
 * quien llama; aquí solo se dice cuánto dura (`AUTH_EMAIL_LINK_TTL_MINUTES`).
 */
final class EmailAuthLinkNotifier implements AuthLinkNotifier
{
    public function __construct(
        private readonly Mailer $mailer,
        #[Config('chefconnect.support_email')]
        private readonly string $supportEmail,
        #[Config('chefconnect.auth.email_link_ttl_minutes')]
        private readonly int $linkTtlMinutes = 60,
    ) {}

    public function sendEmailVerification(Recipient $to, string $url): void
    {
        $es = $to->locale === Locale::Es;
        $expires = $this->expiresIn($to->locale);
        $this->send($to, new EmailContent(
            subject: $es ? 'Confirma tu correo' : 'Confirm your email',
            greeting: $es ? "Hola {$to->name}," : "Hi {$to->name},",
            paragraphs: [
                $es
                    ? "Gracias por registrarte en ChefConnectMX. Para activar tu cuenta confirma tu correo. El enlace vence en {$expires}. Si no fuiste tú, ignora este correo."
                    : "Thanks for signing up for ChefConnectMX. To activate your account, confirm your email. The link expires in {$expires}. If it was not you, ignore this email.",
            ],
            cta: new EmailAction($es ? 'Confirmar mi correo' : 'Confirm my email', $url),
        ));
    }

    public function sendPasswordReset(Recipient $to, string $url): void
    {
        $es = $to->locale === Locale::Es;
        $expires = $this->expiresIn($to->locale);
        $this->send($to, new EmailContent(
            subject: $es ? 'Restablece tu contraseña' : 'Reset your password',
            greeting: $es ? "Hola {$to->name}," : "Hi {$to->name},",
            paragraphs: [
                $es
                    ? "Recibimos una solicitud para restablecer tu contraseña. El enlace vence en {$expires}. Si no fuiste tú, ignora este correo."
                    : "We received a request to reset your password. The link expires in {$expires}. If it was not you, ignore this email.",
            ],
            cta: new EmailAction($es ? 'Elegir nueva contraseña' : 'Choose a new password', $url),
        ));
    }

    /** "una hora" / "one hour" con la vigencia por defecto (60 min), como el texto del TS; si cambia, "2 horas", "30 minutos"… */
    private function expiresIn(Locale $locale): string
    {
        $es = $locale === Locale::Es;
        $minutes = max(1, $this->linkTtlMinutes);
        if ($minutes === 60) {
            return $es ? 'una hora' : 'one hour';
        }
        if ($minutes % 60 === 0) {
            $hours = intdiv($minutes, 60);

            return $es ? "{$hours} horas" : "{$hours} hours";
        }
        if ($minutes === 1) {
            return $es ? '1 minuto' : '1 minute';
        }

        return $es ? "{$minutes} minutos" : "{$minutes} minutes";
    }

    private function send(Recipient $to, EmailContent $content): void
    {
        $this->mailer->send(EmailTemplate::render($to->email, $to->locale, $content, $this->supportEmail));
    }
}
