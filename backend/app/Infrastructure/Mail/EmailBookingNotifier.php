<?php

declare(strict_types=1);

namespace App\Infrastructure\Mail;

use App\Application\Ports\BookingNotifier;
use App\Application\Ports\Mailer;
use App\Application\ReadModels\AllyListItem;
use App\Application\ReadModels\BookingView;
use App\Domain\Booking\RefundOutcome;
use App\Domain\Booking\RejectionCode;
use App\Domain\Shared\Locale;
use Illuminate\Container\Attributes\Config;
use Throwable;

/**
 * Envía los correos de cada cambio de estado de la reserva (RF-18), cada uno en el idioma de su destinatario (equivale a
 * `email-booking-notifier.ts`: mismos asuntos, textos y enlaces). Los textos viven aquí y no en el dominio: cambiar un correo
 * nunca toca reglas de negocio. Los enlaces apuntan al front (`FRONTEND_URL`).
 *
 * Cuando un aviso va a dos personas se intenta enviar a ambas aunque una falle (como el `Promise.all` del TS) y después se
 * relanza el primer error, para que el caso de uso lo registre.
 */
final class EmailBookingNotifier implements BookingNotifier
{
    private const DINER = 'diner';

    private const ALLY = 'ally';

    public function __construct(
        private readonly Mailer $mailer,
        #[Config('chefconnect.frontend_url')]
        private readonly string $frontendUrl,
        /** Número oficial de WhatsApp Business (solo dígitos). Si falta, no se muestra el botón. */
        #[Config('chefconnect.whatsapp_number')]
        private readonly ?string $whatsappNumber,
        #[Config('chefconnect.support_email')]
        private readonly string $supportEmail,
    ) {}

    public function requestReceived(BookingView $view): void
    {
        self::all(
            fn () => $this->send($view, self::ALLY, 'requestReceivedAlly'),
            fn () => $this->send($view, self::DINER, 'requestReceivedDiner'),
        );
    }

    public function requestAccepted(BookingView $view): void
    {
        $this->send($view, self::DINER, 'requestAccepted');
    }

    public function requestRejected(BookingView $view, array $alternatives): void
    {
        $this->send($view, self::DINER, 'requestRejected', $alternatives);
    }

    public function requestExpired(BookingView $view, array $alternatives): void
    {
        $this->send($view, self::DINER, 'requestExpired', $alternatives);
    }

    public function paymentConfirmed(BookingView $view): void
    {
        self::all(
            fn () => $this->send($view, self::DINER, 'paymentConfirmed'),
            fn () => $this->send($view, self::ALLY, 'paymentConfirmed'),
        );
    }

    public function bookingCancelled(BookingView $view, ?RefundOutcome $refund): void
    {
        self::all(
            fn () => $this->send($view, self::DINER, 'bookingCancelled', [], $refund),
            fn () => $this->send($view, self::ALLY, 'bookingCancelled', [], $refund),
        );
    }

    public function reminder(BookingView $view, int $hoursBefore, int $attendanceTranche): void
    {
        $context = ['hours' => $hoursBefore, 'attendance' => $attendanceTranche];
        self::all(
            fn () => $this->send($view, self::DINER, 'reminder', [], null, $context),
            fn () => $this->send($view, self::ALLY, 'reminder', [], null, $context),
        );
    }

    public function allyOnTheWay(BookingView $view): void
    {
        $this->send($view, self::DINER, 'allyOnTheWay');
    }

    public function bookingRescheduled(BookingView $view): void
    {
        self::all(
            fn () => $this->send($view, self::DINER, 'bookingRescheduled'),
            fn () => $this->send($view, self::ALLY, 'bookingRescheduled'),
        );
    }

    public function serviceCompleted(BookingView $view): void
    {
        $this->send($view, self::DINER, 'serviceCompleted');
    }

    // ---- Envío ----------------------------------------------------------------------------

    /**
     * @param  self::DINER|self::ALLY  $who
     * @param  list<AllyListItem>  $alternatives
     * @param  array{hours?: int, attendance?: int}  $context  Datos propios del aviso (tramo del recordatorio).
     */
    private function send(BookingView $view, string $who, string $kind, array $alternatives = [], ?RefundOutcome $refund = null, array $context = []): void
    {
        $locale = $who === self::DINER ? $view->diner->locale : $view->ally->locale;
        $to = $who === self::DINER ? $view->diner->email : $view->ally->email;
        $content = $this->content($view, $who, $locale, $kind, $alternatives, $refund, $context);

        $this->mailer->send(EmailTemplate::render($to, $locale, $content, $this->supportEmail));
    }

    /** Ejecuta todos los envíos aunque alguno falle; relanza el primer error. */
    private static function all(callable ...$sends): void
    {
        $first = null;
        foreach ($sends as $send) {
            try {
                $send();
            } catch (Throwable $error) {
                $first ??= $error;
            }
        }
        if ($first !== null) {
            throw $first;
        }
    }

    // ---- Contenido ------------------------------------------------------------------------

    /**
     * @param  self::DINER|self::ALLY  $who
     * @param  list<AllyListItem>  $alternatives
     * @param  array{hours?: int, attendance?: int}  $context
     */
    private function content(BookingView $view, string $who, Locale $locale, string $kind, array $alternatives, ?RefundOutcome $refund, array $context = []): EmailContent
    {
        $es = $locale === Locale::Es;
        $p = $view->booking->props;
        $folio = $p->folio;
        $allyName = $view->ally->displayName;
        $dinerName = $view->diner->fullName;
        $name = $who === self::DINER ? $dinerName : $allyName;
        $greeting = $es ? "Hola {$name}," : "Hi {$name},";
        $dateText = EmailTemplate::dateTime($p->startsAt, $locale);
        $packageName = $view->package->name->pick($locale);
        $base = rtrim($this->frontendUrl, '/');
        $bookingUrl = "{$base}/{$locale->value}/bookings/{$folio}";
        $requestsUrl = "{$base}/{$locale->value}/ally/requests";
        $whatsapp = $this->whatsappUrl($folio, $locale);

        $details = [
            new EmailDetail($es ? 'Folio' : 'Reference', $folio),
            new EmailDetail($es ? 'Paquete' : 'Package', $packageName),
            new EmailDetail($es ? 'Fecha y hora' : 'Date & time', $dateText),
            new EmailDetail($es ? 'Comensales' : 'Guests', (string) $p->guests),
            new EmailDetail($es ? 'Lugar' : 'Location', "{$p->address} ({$view->zone->name})"),
            $who === self::DINER
                ? new EmailDetail('Total', $p->total->format($locale))
                : new EmailDetail($es ? 'Recibirás' : 'You receive', $p->allyPayout->format($locale)),
        ];
        $withDiner = $details;
        if ($who === self::ALLY) {
            $withDiner[] = new EmailDetail($es ? 'Comensal' : 'Guest', $dinerName);
            // Los datos de salud solo se comparten con el aliado si el comensal dio su consentimiento expreso.
            if ($p->dietaryRestrictions !== null && $p->dietaryRestrictions !== '' && $p->sensitiveDataConsentAt !== null) {
                $withDiner[] = new EmailDetail($es ? 'Restricciones alimentarias' : 'Dietary restrictions', $p->dietaryRestrictions);
            }
            // Alergias estructuradas (P-05): mismo consentimiento que la restricción alimentaria.
            if ($p->allergens !== [] && $p->sensitiveDataConsentAt !== null) {
                $withDiner[] = new EmailDetail($es ? 'Alergias' : 'Allergies', AllergenLabels::describe($p->allergens, $p->allergySeverity, $locale));
            }
        }
        $allergyLine = $p->allergens === [] ? null : AllergenLabels::describe($p->allergens, $p->allergySeverity, $locale);
        $panelUrl = "{$base}/{$locale->value}/ally/today";

        switch ($kind) {
            case 'requestReceivedAlly':
                $deadline = EmailTemplate::dateTime($p->acceptanceDeadline, $locale);

                return new EmailContent(
                    subject: $es ? "Nueva solicitud de reserva {$folio}" : "New booking request {$folio}",
                    greeting: $greeting,
                    paragraphs: [
                        $es
                            ? "{$dinerName} quiere reservarte. Tienes hasta el {$deadline} para aceptar o rechazar; si no respondes, la solicitud se cierra sin cobro."
                            : "{$dinerName} would like to book you. You have until {$deadline} to accept or decline; if you don't answer, the request closes with no charge.",
                    ],
                    details: $withDiner,
                    cta: new EmailAction($es ? 'Responder solicitud' : 'Answer request', $requestsUrl),
                );

            case 'requestReceivedDiner':
                return new EmailContent(
                    subject: $es ? "Recibimos tu solicitud {$folio}" : "We received your request {$folio}",
                    greeting: $greeting,
                    paragraphs: [
                        $es
                            ? "Enviamos tu solicitud a {$allyName}. Todavía no se te cobra nada: cuando la acepte te enviaremos el enlace de pago."
                            : "We sent your request to {$allyName}. You haven't been charged: once they accept, we'll send you the payment link.",
                    ],
                    details: $details,
                    cta: new EmailAction($es ? 'Ver mi reserva' : 'View my booking', $bookingUrl),
                );

            case 'requestAccepted':
                $deadline = $p->paymentDeadline !== null ? EmailTemplate::dateTime($p->paymentDeadline, $locale) : '';
                $paragraphs = [
                    $es
                        ? "¡Buenas noticias! {$allyName} aceptó tu solicitud y apartó la fecha. Para confirmar tu reserva paga antes del {$deadline}; si no, la fecha se libera."
                        : "Good news! {$allyName} accepted your request and held the date. Pay before {$deadline} to confirm; otherwise the date is released.",
                ];
                if ($p->nonRefundable) {
                    $paragraphs[] = $es
                        ? 'Aviso: como el evento es a 7 días o menos, esta reserva no es reembolsable una vez pagada.'
                        : 'Notice: because the event is 7 days away or less, this booking is non-refundable once paid.';
                }

                return new EmailContent(
                    subject: $es ? "{$allyName} aceptó tu solicitud: paga para confirmar" : "{$allyName} accepted: pay to confirm",
                    greeting: $greeting,
                    paragraphs: $paragraphs,
                    details: $details,
                    cta: $p->checkoutUrl !== null && $p->checkoutUrl !== ''
                        ? new EmailAction($es ? 'Pagar con Mercado Pago' : 'Pay with Mercado Pago', $p->checkoutUrl)
                        : new EmailAction($es ? 'Ver mi reserva' : 'View my booking', $bookingUrl),
                );

            case 'requestRejected':
            case 'requestExpired':
                $rejected = $kind === 'requestRejected';
                $paragraphs = [
                    $rejected
                        ? ($es ? "{$allyName} no pudo aceptar esa fecha. No se te cobró nada." : "{$allyName} couldn't take that date. You were not charged.")
                        : ($es ? 'La solicitud venció sin completarse y la fecha se liberó. No se te cobró nada.' : 'The request expired and the date was released. You were not charged.'),
                ];
                // El mensaje que escribió el aliado al rechazar (A-02, plantillas de mensaje).
                $message = $rejected ? RejectionCode::messageOf($p->rejectionReason) : null;
                if ($message !== null) {
                    $paragraphs[] = $es ? "Mensaje de {$allyName}: «{$message}»" : "Message from {$allyName}: “{$message}”";
                }
                if ($alternatives !== []) {
                    $names = implode(', ', array_map(static fn (AllyListItem $ally): string => $ally->displayName, $alternatives));
                    $paragraphs[] = $es
                        ? "Estos aliados están disponibles en tu zona y fecha: {$names}."
                        : "These allies are available in your area and date: {$names}.";
                }

                return new EmailContent(
                    subject: $rejected
                        ? ($es ? "{$allyName} no puede atender tu solicitud" : "{$allyName} can't take your request")
                        : ($es ? "Tu solicitud {$folio} venció" : "Your request {$folio} expired"),
                    greeting: $greeting,
                    paragraphs: $paragraphs,
                    details: $details,
                    cta: new EmailAction($es ? 'Buscar otro aliado' : 'Find another ally', "{$base}/{$locale->value}/allies"),
                );

            case 'paymentConfirmed':
                return new EmailContent(
                    subject: $es ? "Reserva confirmada {$folio}" : "Booking confirmed {$folio}",
                    greeting: $greeting,
                    paragraphs: [
                        $who === self::DINER
                            ? ($es
                                ? 'Recibimos tu pago: ¡tu reserva está confirmada! En breve nuestro equipo creará un grupo de WhatsApp contigo y con tu aliado para coordinar los detalles.'
                                : 'We received your payment: your booking is confirmed! Our team will shortly create a WhatsApp group with you and your ally to coordinate the details.')
                            : ($es
                                ? "El comensal pagó y la reserva está confirmada. Nuestro equipo creará un grupo de WhatsApp para coordinar con {$dinerName}."
                                : "The guest paid and the booking is confirmed. Our team will create a WhatsApp group to coordinate with {$dinerName}."),
                    ],
                    details: $withDiner,
                    cta: $whatsapp !== null
                        ? new EmailAction($es ? 'Escribir por WhatsApp' : 'Message us on WhatsApp', $whatsapp)
                        : new EmailAction($es ? 'Ver mi reserva' : 'View my booking', $bookingUrl),
                );

            case 'bookingCancelled':
                $paragraphs = [$es ? 'La reserva fue cancelada.' : 'The booking was cancelled.'];
                if ($who === self::DINER) {
                    $paragraphs[] = self::refundSentence($refund, $locale);
                }

                return new EmailContent(
                    subject: $es ? "Reserva cancelada {$folio}" : "Booking cancelled {$folio}",
                    greeting: $greeting,
                    paragraphs: $paragraphs,
                    details: $withDiner,
                );

            case 'reminder':
                // Recordatorios por tramo (A-04). El del tramo de asistencia le pide al aliado confirmarla; los más cortos le
                // recuerdan el check-in.
                $hours = $context['hours'] ?? 24;
                $attendance = $context['attendance'] ?? 24;
                if ($who === self::ALLY) {
                    $paragraphs = match (true) {
                        $hours === $attendance => [$es
                            ? "Tu evento es en las próximas {$hours} horas. Confirma tu asistencia desde tu panel para que el comensal y nuestro equipo sepan que todo sigue en pie."
                            : "Your event is within the next {$hours} hours. Confirm your attendance from your dashboard so the guest and our team know everything is on."],
                        $hours < $attendance => [$es
                            ? 'Tu evento empieza pronto. Cuando salgas marca «Voy en camino» en tu panel; al llegar, «Inicié», y al terminar, «Terminé».'
                            : 'Your event starts soon. When you leave, tap “On my way” in your dashboard; when you arrive, “Started”; and when you’re done, “Finished”.'],
                        default => [$es
                            ? 'Lista previa: confirma compras e ingredientes, equipo, traslado y los platillos elegidos, y revisa las alergias del comensal.'
                            : 'Checklist: confirm groceries and ingredients, equipment, transport and the chosen dishes, and review the guest’s allergies.'],
                    };

                    return new EmailContent(
                        subject: $hours === $attendance
                            ? ($es ? "Confirma tu asistencia: evento {$folio} del {$dateText}" : "Confirm your attendance: event {$folio} on {$dateText}")
                            : ($es ? "Recordatorio: evento {$folio} el {$dateText}" : "Reminder: event {$folio} on {$dateText}"),
                        greeting: $greeting,
                        paragraphs: $paragraphs,
                        details: $withDiner,
                        cta: new EmailAction($hours === $attendance ? ($es ? 'Confirmar asistencia' : 'Confirm attendance') : ($es ? 'Abrir mi panel' : 'Open my dashboard'), $panelUrl),
                    );
                }

                $paragraphs = [match (true) {
                    $hours >= 48 => $es
                        ? "Tu evento con {$allyName} es el {$dateText}. Revisa que la dirección, el número de invitados y las alergias estén correctos; si algo cambió, escríbenos cuanto antes."
                        : "Your event with {$allyName} is on {$dateText}. Check that the address, number of guests and allergies are right; if anything changed, write to us as soon as possible.",
                    $hours >= 24 => $es
                        ? "Tu evento con {$allyName} es en las próximas {$hours} horas. Ten listo el espacio y la cocina para su llegada."
                        : "Your event with {$allyName} is within the next {$hours} hours. Have the space and kitchen ready for their arrival.",
                    default => $es
                        ? "{$allyName} llegará pronto. Te avisaremos por correo cuando vaya en camino."
                        : "{$allyName} will arrive soon. We'll email you when they're on the way.",
                }];
                if ($allergyLine !== null) {
                    $paragraphs[] = ($es ? 'Alergias registradas: ' : 'Allergies on file: ').$allergyLine;
                }

                return new EmailContent(
                    subject: $es ? "Recordatorio: tu evento {$folio} es el {$dateText}" : "Reminder: your event {$folio} is on {$dateText}",
                    greeting: $greeting,
                    paragraphs: $paragraphs,
                    details: $details,
                    cta: $whatsapp !== null
                        ? new EmailAction($es ? 'Contactar al equipo' : 'Contact the team', $whatsapp)
                        : new EmailAction($es ? 'Ver reserva' : 'View booking', $bookingUrl),
                );

            case 'allyOnTheWay':
                return new EmailContent(
                    subject: $es ? "{$allyName} va en camino" : "{$allyName} is on the way",
                    greeting: $greeting,
                    paragraphs: [
                        $es
                            ? "{$allyName} salió hacia tu evento del {$dateText}. Si necesitas algo, escríbenos."
                            : "{$allyName} has left for your event on {$dateText}. If you need anything, write to us.",
                    ],
                    details: $details,
                    cta: $whatsapp !== null
                        ? new EmailAction($es ? 'Contactar al equipo' : 'Contact the team', $whatsapp)
                        : new EmailAction($es ? 'Ver mi reserva' : 'View my booking', $bookingUrl),
                );

            case 'bookingRescheduled':
                return new EmailContent(
                    subject: $es ? "Reserva reprogramada {$folio}" : "Booking rescheduled {$folio}",
                    greeting: $greeting,
                    paragraphs: [
                        $es ? "La reserva se reprogramó sin costo. Nueva fecha: {$dateText}." : "The booking was rescheduled at no cost. New date: {$dateText}.",
                    ],
                    details: $withDiner,
                    cta: new EmailAction($es ? 'Ver reserva' : 'View booking', $bookingUrl),
                );

            case 'serviceCompleted':
                return new EmailContent(
                    subject: $es ? '¿Cómo te fue? Cuéntanos tu experiencia' : 'How was it? Tell us about your experience',
                    greeting: $greeting,
                    paragraphs: [
                        $es
                            ? "Esperamos que hayas disfrutado la experiencia con {$allyName}. Si hubo algún problema, puedes reportarlo dentro de las siguientes horas desde tu reserva."
                            : "We hope you enjoyed your experience with {$allyName}. If anything went wrong, you can report it from your booking within the claim window.",
                    ],
                    details: $details,
                    cta: new EmailAction($es ? 'Ver mi reserva' : 'View my booking', $bookingUrl),
                    footnote: "{$base}/{$locale->value}/{$view->ally->type->urlSegment($locale)}/{$view->ally->slug}",
                );
        }

        throw new \LogicException("Tipo de correo de reserva desconocido: {$kind}");
    }

    private function whatsappUrl(string $folio, Locale $locale): ?string
    {
        if ($this->whatsappNumber === null || $this->whatsappNumber === '') {
            return null;
        }
        $text = $locale === Locale::Es
            ? "Hola, escribo sobre mi reserva {$folio}"
            : "Hi, I'm writing about my booking {$folio}";

        return "https://wa.me/{$this->whatsappNumber}?text=".EmailTemplate::encodeUriComponent($text);
    }

    private static function refundSentence(?RefundOutcome $refund, Locale $locale): string
    {
        $es = $locale === Locale::Es;
        if ($refund === null) {
            return $es
                ? 'No hubo cargos, así que no hay nada que reembolsar.'
                : 'There were no charges, so there is nothing to refund.';
        }
        if ($refund->refund->isZero()) {
            return $es
                ? 'Según la política de cancelación, esta reserva no tiene reembolso.'
                : 'Under the cancellation policy this booking is not refundable.';
        }

        return $es
            ? "Te reembolsaremos {$refund->refund->format(Locale::Es)}. Nuestro equipo procesa el reembolso en los siguientes días hábiles."
            : "We will refund {$refund->refund->format(Locale::En)}. Our team processes refunds within the next business days.";
    }
}
