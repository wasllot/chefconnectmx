<?php

declare(strict_types=1);

namespace App\Infrastructure\Mail;

use App\Application\Ports\AccountNotifier;
use App\Application\Ports\Mailer;
use App\Application\Ports\Recipient;
use App\Domain\Booking\ClaimType;
use App\Domain\Shared\Locale;
use App\Domain\Shared\Money;
use Illuminate\Container\Attributes\Config;

/**
 * Avisos que no son de una reserva: solicitudes de aliados, moderación, liquidaciones y reclamaciones (equivale a
 * `email-account-notifier.ts`: mismos asuntos, textos y enlaces). Los avisos al equipo van al buzón `SUPPORT_EMAIL`, en español.
 */
final class EmailAccountNotifier implements AccountNotifier
{
    private const CLAIM_LABELS = [
        'es' => ['noncompliance' => 'incumplimiento del servicio', 'health' => 'afectación a la salud', 'damage' => 'daños'],
        'en' => ['noncompliance' => 'service not delivered', 'health' => 'health impact', 'damage' => 'damages'],
    ];

    public function __construct(
        private readonly Mailer $mailer,
        #[Config('chefconnect.frontend_url')]
        private readonly string $frontendUrl,
        /** Buzón del equipo (solicitudes de aliados, reclamaciones). */
        #[Config('chefconnect.support_email')]
        private readonly string $supportEmail,
    ) {}

    public function allyApplicationReceived(string $allyName, string $applicantEmail): void
    {
        $this->send($this->support(), Locale::Es, new EmailContent(
            subject: "Nueva solicitud de aliado: {$allyName}",
            greeting: 'Equipo ChefConnectMX,',
            paragraphs: [
                "{$allyName} ({$applicantEmail}) envió su solicitud de alta. Revisa sus documentos y apruébala o recházala.",
            ],
            cta: new EmailAction('Revisar solicitudes', $this->url(Locale::Es, 'admin/allies')),
        ));
    }

    public function allyApplicationReviewed(Recipient $to, bool $approved, ?string $note): void
    {
        $es = $to->locale === Locale::Es;
        $paragraphs = $approved
            ? [
                $es
                    ? 'Verificamos tus datos y documentos: ya eres aliado de ChefConnectMX. Completa tu perfil (biografía, fotos, platillos, de 3 a 4 paquetes, precios, horario y CLABE) y publícalo para empezar a recibir solicitudes.'
                    : 'We verified your details and documents: you are now a ChefConnectMX ally. Complete your profile (bio, photos, dishes, 3 to 4 packages, prices, schedule and bank account) and publish it to start receiving requests.',
            ]
            : array_values(array_filter([
                $es ? 'Por ahora no pudimos aprobar tu solicitud.' : "We couldn't approve your application at this time.",
                $note !== null && $note !== '' ? ($es ? 'Motivo: ' : 'Reason: ').$note : null,
                $es ? 'Puedes corregir lo necesario y volver a enviarla.' : 'You can fix what is needed and submit it again.',
            ], static fn (?string $paragraph): bool => $paragraph !== null));

        $this->send($to, $to->locale, new EmailContent(
            subject: $approved
                ? ($es ? '¡Tu solicitud fue aprobada!' : 'Your application was approved!')
                : ($es ? 'Sobre tu solicitud en ChefConnectMX' : 'About your ChefConnectMX application'),
            greeting: self::greeting($to),
            paragraphs: $paragraphs,
            cta: new EmailAction($es ? 'Ir a mi panel' : 'Go to my dashboard', $this->url($to->locale, 'ally/profile')),
        ));
    }

    public function allyWarned(Recipient $to, bool $removed, string $reason): void
    {
        $es = $to->locale === Locale::Es;
        $this->send($to, $to->locale, new EmailContent(
            subject: $removed
                ? ($es ? 'Tu cuenta de aliado fue dada de baja' : 'Your ally account was removed')
                : ($es ? 'Aviso por contratación fuera de la plataforma' : 'Notice about booking outside the platform'),
            greeting: self::greeting($to),
            paragraphs: [
                $removed
                    ? ($es
                        ? 'Por reincidir en la contratación fuera de la plataforma, tu cuenta fue dada de baja de la comunidad.'
                        : 'Because of repeated booking outside the platform, your account was removed from the community.')
                    : ($es
                        ? 'Detectamos una contratación fuera de la plataforma. Es una primera falta y solo es un aviso: una segunda implica la baja de la comunidad.'
                        : 'We detected a booking made outside the platform. This is a first offense and only a warning: a second one means removal from the community.'),
                ($es ? 'Detalle: ' : 'Details: ').$reason,
            ],
        ));
    }

    public function payoutRegistered(Recipient $to, Money $amount, string $reference, int $bookingCount): void
    {
        $es = $to->locale === Locale::Es;
        $this->send($to, $to->locale, new EmailContent(
            subject: $es ? 'Te enviamos una transferencia' : 'We sent you a transfer',
            greeting: self::greeting($to),
            paragraphs: [
                $es
                    ? "Registramos una transferencia por {$amount->format(Locale::Es)} que cubre {$bookingCount} servicio(s)."
                    : "We recorded a transfer of {$amount->format(Locale::En)} covering {$bookingCount} service(s).",
            ],
            details: [new EmailDetail($es ? 'Referencia' : 'Reference', $reference)],
        ));
    }

    public function claimOpened(string $folio, ClaimType $type, string $description, Recipient $diner, Recipient $ally): void
    {
        $this->send($this->support(), Locale::Es, new EmailContent(
            subject: "Reclamación abierta: {$folio}",
            greeting: 'Equipo ChefConnectMX,',
            paragraphs: [
                "{$diner->name} abrió una reclamación por ".self::claimLabel($type, Locale::Es).'. El pago al aliado queda retenido hasta resolverla.',
                $description,
            ],
            cta: new EmailAction('Resolver reclamación', $this->url(Locale::Es, 'admin/claims')),
        ));

        $es = $ally->locale === Locale::Es;
        $this->send($ally, $ally->locale, new EmailContent(
            subject: $es ? "Reclamación sobre la reserva {$folio}" : "Claim on booking {$folio}",
            greeting: self::greeting($ally),
            paragraphs: [
                $es
                    ? 'El comensal reportó un '.self::claimLabel($type, Locale::Es).'. Nuestro equipo la revisará; mientras tanto el pago de esta reserva queda en pausa.'
                    : 'The guest reported a '.self::claimLabel($type, Locale::En).'. Our team will review it; meanwhile the payout for this booking is on hold.',
                $es
                    ? 'Puedes responder con tu versión y tu evidencia (fotos o PDF) desde tu panel, antes de que venza el plazo que ahí se indica.'
                    : 'You can respond with your side of the story and your evidence (photos or PDF) from your dashboard, before the deadline shown there.',
            ],
            cta: new EmailAction($es ? 'Responder la reclamación' : 'Respond to the claim', $this->url($ally->locale, 'ally/claims')),
        ));
    }

    public function claimResolved(string $folio, string $resolution, Recipient $diner, Recipient $ally): void
    {
        foreach ([$diner, $ally] as $person) {
            $es = $person->locale === Locale::Es;
            $this->send($person, $person->locale, new EmailContent(
                subject: $es ? "Reclamación resuelta: {$folio}" : "Claim resolved: {$folio}",
                greeting: self::greeting($person),
                paragraphs: [
                    $es ? 'La reclamación fue revisada y resuelta.' : 'The claim was reviewed and resolved.',
                    ($es ? 'Resolución: ' : 'Resolution: ').$resolution,
                ],
            ));
        }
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

    private static function claimLabel(ClaimType $type, Locale $locale): string
    {
        return self::CLAIM_LABELS[$locale->value][$type->value];
    }

    private function send(Recipient $to, Locale $locale, EmailContent $content): void
    {
        $this->mailer->send(EmailTemplate::render($to->email, $locale, $content, $this->supportEmail));
    }
}
