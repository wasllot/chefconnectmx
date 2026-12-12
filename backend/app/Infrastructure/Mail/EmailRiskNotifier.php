<?php

declare(strict_types=1);

namespace App\Infrastructure\Mail;

use App\Application\Ports\Mailer;
use App\Application\Ports\Recipient;
use App\Application\Ports\Risk\RiskNotifier;
use App\Domain\Shared\Locale;
use App\Domain\Shared\Money;
use DateTimeImmutable;
use Illuminate\Container\Attributes\Config;

/** Avisos de dinero y riesgo (F5): contracargos, cambio de CLABE y respuesta del aliado a una reclamación. */
final class EmailRiskNotifier implements RiskNotifier
{
    public function __construct(
        private readonly Mailer $mailer,
        #[Config('chefconnect.frontend_url')]
        private readonly string $frontendUrl,
        #[Config('chefconnect.support_email')]
        private readonly string $supportEmail,
    ) {}

    public function disputeOpened(?string $folio, Money $amount, DateTimeImmutable $deadline, ?Recipient $ally): void
    {
        $this->send($this->support(), Locale::Es, new EmailContent(
            subject: $folio === null ? 'Contracargo sin reserva asociada' : "Contracargo recibido: {$folio}",
            greeting: 'Equipo ChefConnectMX,',
            paragraphs: [
                $folio === null
                    ? 'Llegó un contracargo sobre un pago que no pudimos asociar a ninguna reserva. Revísalo en el panel.'
                    : 'La pasarela notificó un contracargo. El pago al aliado de esta reserva queda retenido mientras la disputa siga abierta.',
                'Descarga el paquete de evidencia y respóndelo antes de la fecha límite (los días son corridos).',
            ],
            details: [
                new EmailDetail('Monto en disputa', $amount->format(Locale::Es)),
                new EmailDetail('Fecha límite', EmailTemplate::dateTime($deadline, Locale::Es)),
            ],
            cta: new EmailAction('Ver contracargos', $this->url(Locale::Es, 'admin/disputes')),
        ));

        if ($ally === null || $folio === null) {
            return;
        }
        $es = $ally->locale === Locale::Es;
        $this->send($ally, $ally->locale, new EmailContent(
            subject: $es ? "Retenemos el pago de la reserva {$folio}" : "We're holding the payout for booking {$folio}",
            greeting: self::greeting($ally),
            paragraphs: [
                $es
                    ? 'El banco del comensal abrió un contracargo (desconocimiento del cargo) sobre esta reserva. Mientras se resuelve, el pago de este servicio queda retenido.'
                    : "The guest's bank opened a chargeback on this booking. While it's resolved, the payout for this service is on hold.",
                $es
                    ? 'Si tienes fotos del servicio u otra evidencia, compártela con nuestro equipo: nos ayuda a defender el cobro.'
                    : 'If you have photos of the service or other evidence, share it with our team: it helps us defend the charge.',
            ],
            cta: new EmailAction($es ? 'Ver mis ganancias' : 'See my earnings', $this->url($ally->locale, 'ally/earnings')),
        ));
    }

    public function clabeChanged(Recipient $ally, string $last4, ?DateTimeImmutable $heldUntil, bool $blocked): void
    {
        $es = $ally->locale === Locale::Es;
        $paragraphs = [
            $es
                ? "Registramos un cambio de la CLABE donde recibes tus pagos. La nueva termina en {$last4}."
                : "We recorded a change to the bank account (CLABE) where you receive payouts. The new one ends in {$last4}.",
        ];
        if ($heldUntil !== null) {
            $paragraphs[] = $es
                ? 'Por seguridad, tu siguiente pago se retiene hasta el '.EmailTemplate::dateTime($heldUntil, Locale::Es).'.'
                : 'For your security, your next payout is held until '.EmailTemplate::dateTime($heldUntil, Locale::En).'.';
        }
        if ($blocked) {
            $paragraphs[] = $es
                ? 'Como la CLABE cambió varias veces en poco tiempo, tus pagos quedan en revisión hasta que nuestro equipo te contacte.'
                : 'Because the account changed several times in a short period, your payouts are under review until our team contacts you.';
        }
        $paragraphs[] = $es
            ? "Si no hiciste este cambio, escríbenos de inmediato a {$this->supportEmail}."
            : "If you didn't make this change, contact us right away at {$this->supportEmail}.";

        $this->send($ally, $ally->locale, new EmailContent(
            subject: $es ? 'Cambiaste tu CLABE de pagos' : 'Your payout bank account changed',
            greeting: self::greeting($ally),
            paragraphs: $paragraphs,
            cta: new EmailAction($es ? 'Ver mis ganancias' : 'See my earnings', $this->url($ally->locale, 'ally/earnings')),
        ));
    }

    public function claimAnswered(string $folio, string $allyName): void
    {
        $this->send($this->support(), Locale::Es, new EmailContent(
            subject: "El aliado respondió la reclamación {$folio}",
            greeting: 'Equipo ChefConnectMX,',
            paragraphs: ["{$allyName} envió su versión (y, si la adjuntó, su evidencia). Ya puedes resolver la reclamación."],
            cta: new EmailAction('Resolver reclamación', $this->url(Locale::Es, 'admin/claims')),
        ));
    }

    private function support(): Recipient
    {
        return new Recipient('ChefConnectMX', $this->supportEmail, Locale::Es);
    }

    private function url(Locale $locale, string $path): string
    {
        return rtrim($this->frontendUrl, '/')."/{$locale->value}/{$path}";
    }

    private static function greeting(Recipient $to): string
    {
        return $to->locale === Locale::Es ? "Hola {$to->name}," : "Hi {$to->name},";
    }

    private function send(Recipient $to, Locale $locale, EmailContent $content): void
    {
        $this->mailer->send(EmailTemplate::render($to->email, $locale, $content, $this->supportEmail));
    }
}
