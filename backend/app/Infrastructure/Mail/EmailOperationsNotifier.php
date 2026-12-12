<?php

declare(strict_types=1);

namespace App\Infrastructure\Mail;

use App\Application\Ports\Mailer;
use App\Application\ReadModels\Panels\UnconfirmedAttendance;
use App\Application\UseCases\Panels\Admin\OperationsNotifier;
use App\Domain\Shared\Locale;
use Illuminate\Container\Attributes\Config;

/**
 * Avisos de operación al buzón del equipo (`chefconnect.support_email`), en español, por la bandeja de salida de siempre (`Mailer`,
 * M-07). En la bandeja quedan como `operations.<aviso>` (`EmailKind`).
 */
final class EmailOperationsNotifier implements OperationsNotifier
{
    public function __construct(
        private readonly Mailer $mailer,
        #[Config('chefconnect.frontend_url')]
        private readonly string $frontendUrl,
        #[Config('chefconnect.support_email')]
        private readonly string $supportEmail,
    ) {}

    public function attendanceUnconfirmed(UnconfirmedAttendance $booking, int $alertHours): void
    {
        $content = new EmailContent(
            subject: "Asistencia sin confirmar: {$booking->folio}",
            greeting: 'Equipo ChefConnectMX,',
            paragraphs: [
                "{$booking->allyName} no ha confirmado su asistencia y el evento empieza en {$alertHours} h o menos. Contáctalo para "
                .'asegurar el servicio; si no puede ir, busca un reemplazo o cancela con reembolso desde el detalle de la reserva.',
                'La reserva sigue en la cola de trabajo hasta que el aliado confirme (o marque «Voy en camino») o el evento termine.',
            ],
            details: [
                new EmailDetail('Reserva', $booking->folio),
                new EmailDetail('Evento', EmailTemplate::dateTime($booking->startsAt, Locale::Es)),
                new EmailDetail('Aliado', $booking->allyName),
                new EmailDetail('Contacto', "{$booking->allyEmail} · {$booking->allyPhone}"),
                new EmailDetail('Comensal', $booking->dinerName),
            ],
            cta: new EmailAction('Ver la reserva', rtrim($this->frontendUrl, '/').'/es/admin/bookings/'.rawurlencode($booking->folio)),
        );

        $this->mailer->send(EmailTemplate::render($this->supportEmail, Locale::Es, $content, $this->supportEmail));
    }
}
