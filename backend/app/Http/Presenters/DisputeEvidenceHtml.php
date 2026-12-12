<?php

declare(strict_types=1);

namespace App\Http\Presenters;

use App\Application\ReadModels\Risk\DisputeBookingFacts;
use App\Application\ReadModels\Risk\DisputeEvidence;
use App\Application\ReadModels\Risk\EvidenceEvent;
use App\Domain\Shared\Locale;
use App\Domain\Shared\MexicoTime;
use DateTimeImmutable;

/**
 * Paquete de evidencia de un contracargo (M-04) como HTML imprimible (A4, se guarda como PDF desde el navegador) para responder la
 * disputa en Mercado Pago, que acepta hasta 10 archivos de 10 MB: aceptación de los T&C (versión y hora), folio, aceptación del
 * aliado y pago, el servicio, el check-in del aliado y la confirmación de alergias si existen, y el historial (pagos, correos
 * enviados, reclamaciones, reseña y bitácora). Todo dato de usuarios se escapa. Fechas en hora del centro de México.
 */
final class DisputeEvidenceHtml
{
    public static function render(DisputeEvidence $evidence, DateTimeImmutable $generatedAt): string
    {
        $d = $evidence->dispute;
        $booking = $evidence->booking;
        $title = 'Evidencia del contracargo '.($d->folio ?? $d->providerDisputeId);

        $dispute = self::table([
            'Contracargo (pasarela)' => "{$d->provider} · {$d->providerDisputeId}",
            'Pago disputado' => $d->providerPaymentId ?? '—',
            'Monto en disputa' => $d->amount->format(Locale::Es),
            'Motivo informado' => $d->reason ?? '—',
            'Abierto' => self::when($d->openedAt),
            'Fecha límite (días corridos)' => self::when($d->deadlineAt),
            'Estado' => $d->status->value.($d->providerStatus === null ? '' : " (pasarela: {$d->providerStatus})"),
        ]);

        $body = $booking === null
            ? '<p class="warn">Este contracargo no se pudo asociar a una reserva de ChefConnectMX: no hay evidencia de servicio que adjuntar.</p>'
            : self::bookingSections($booking).self::eventsSection($evidence->events);

        return '<!doctype html><html lang="es"><head><meta charset="utf-8"><title>'.self::e($title).'</title>'
            .'<style>'
            .'body{font-family:Montserrat,Helvetica,Arial,sans-serif;color:#212529;margin:32px;font-size:13px;line-height:1.5}'
            .'h1{font-size:20px;margin:0 0 4px}h2{font-size:15px;margin:24px 0 8px;border-bottom:2px solid #B28D42;padding-bottom:4px}'
            .'table{width:100%;border-collapse:collapse}th,td{text-align:left;vertical-align:top;padding:5px 8px;border-bottom:1px solid #E7E1D3}'
            .'th{width:34%;color:#6b7280;font-weight:600}.muted{color:#6b7280}.warn{background:#FFF4E5;padding:10px;border-radius:6px}'
            .'@media print{body{margin:12mm}a{color:inherit}}'
            .'</style></head><body>'
            .'<h1>'.self::e($title).'</h1>'
            .'<p class="muted">ChefConnectMX · Generado el '.self::e(self::when($generatedAt)).' (hora del centro de México)</p>'
            .'<h2>Disputa</h2>'.$dispute
            .$body
            .'</body></html>';
    }

    private static function bookingSections(DisputeBookingFacts $b): string
    {
        $service = self::table([
            'Folio' => $b->folio,
            'Estado de la reserva' => $b->status,
            'Paquete' => $b->packageName->es,
            'Aliado' => "{$b->allyName} ({$b->allyType})",
            'Inicio del servicio' => self::when($b->startsAt),
            'Fin del servicio' => self::when($b->endsAt),
            'Servicio concluido (sistema)' => self::maybe($b->completedAt),
            'Lugar' => "{$b->address} · {$b->zoneName}",
            'Invitados' => (string) $b->guests,
            'Total cobrado' => $b->total->format(Locale::Es),
        ]);
        $consent = self::table([
            'Comensal' => $b->dinerName,
            'Correo' => $b->dinerEmail,
            'Teléfono' => $b->dinerPhone,
            'Solicitud enviada' => self::when($b->requestedAt),
            'Términos y Condiciones aceptados' => "versión {$b->termsVersion}, el ".self::when($b->termsAcceptedAt),
            'Aceptada por el aliado' => self::maybe($b->acceptedAt),
            'Pago confirmado' => self::maybe($b->paidAt),
        ]);
        $checkIn = self::table([
            'Aliado en camino' => self::maybe($b->onTheWayAt),
            'Servicio iniciado' => self::maybe($b->startedAt),
            'Servicio terminado' => self::maybe($b->finishedAt),
        ]);
        $allergies = self::table([
            'Alergias declaradas' => $b->allergens ?? 'Sin registro',
            'Gravedad' => $b->allergySeverity ?? '—',
            'Confirmadas por el aliado' => self::maybe($b->allergiesConfirmedAt),
        ]);

        return '<h2>Aceptación y pago</h2>'.$consent
            .'<h2>Servicio contratado</h2>'.$service
            .'<h2>Check-in del aliado</h2>'.$checkIn
            .'<h2>Alergias</h2>'.$allergies;
    }

    /** @param  list<EvidenceEvent>  $events */
    private static function eventsSection(array $events): string
    {
        if ($events === []) {
            return '<h2>Historial</h2><p class="muted">Sin movimientos registrados.</p>';
        }
        $rows = '';
        foreach ($events as $event) {
            $rows .= '<tr><td style="white-space:nowrap">'.self::e(self::when($event->at)).'</td><td>'.self::e($event->summary)
                .($event->detail === null ? '' : '<br><span class="muted">'.self::e($event->detail).'</span>').'</td></tr>';
        }

        return '<h2>Historial (pagos, correos enviados, reclamaciones, reseña y bitácora)</h2><table>'.$rows.'</table>';
    }

    /** @param  array<string, string>  $rows */
    private static function table(array $rows): string
    {
        $html = '<table>';
        foreach ($rows as $label => $value) {
            $html .= '<tr><th>'.self::e($label).'</th><td>'.self::e($value).'</td></tr>';
        }

        return $html.'</table>';
    }

    private static function when(DateTimeImmutable $at): string
    {
        return $at->setTimezone(MexicoTime::zone())->format('Y-m-d H:i');
    }

    private static function maybe(?DateTimeImmutable $at): string
    {
        return $at === null ? 'Sin registro' : self::when($at);
    }

    private static function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }
}
