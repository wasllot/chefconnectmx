<?php

declare(strict_types=1);

namespace App\Infrastructure\Mail;

use App\Application\Ports\EmailMessage;
use App\Domain\Shared\Locale;
use App\Domain\Shared\MexicoTime;
use DateTimeImmutable;

/**
 * Plantilla de los correos (equivale a `email-templates.ts`): convierte el contenido estructurado en la versión de texto y la de
 * HTML, con la marca del sitio (dorado #B28D42, negro y fondo crema; el texto sobre dorado va en negro por contraste). Todo dato
 * que viene de usuarios se escapa antes de ponerlo en el HTML.
 *
 * También da formato a fechas y enlaces igual que el TS (`Intl.DateTimeFormat`, `encodeURIComponent`) sin depender de la
 * extensión `intl`, que no es obligatoria en el servidor.
 */
final class EmailTemplate
{
    public const GOLD = '#B28D42';

    /** Negro del texto sobre dorado (token `night` del front). */
    public const INK = '#0A0A0A';

    private const CHARCOAL = '#212529';

    private const MUTED = '#6b7280';

    private const CREAM = '#F6F4EF';

    private const WEEKDAYS = [
        'es' => [1 => 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado', 'domingo'],
        'en' => [1 => 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'],
    ];

    private const MONTHS = [
        'es' => [1 => 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'],
        'en' => [1 => 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'],
    ];

    /** Escapa texto de usuarios (nombres, direcciones, notas) antes de ponerlo en HTML (`escapeHtml` del TS). */
    public static function escape(string $value): string
    {
        return strtr($value, ['&' => '&amp;', '<' => '&lt;', '>' => '&gt;', '"' => '&quot;', "'" => '&#39;']);
    }

    /** Convierte el contenido estructurado en correo de texto plano y HTML (`renderEmail` del TS). */
    public static function render(string $to, Locale $locale, EmailContent $content, string $supportEmail): EmailMessage
    {
        $footer = $locale === Locale::Es
            ? "ChefConnectMX · ¿Dudas? Escríbenos a {$supportEmail}"
            : "ChefConnectMX · Questions? Write to {$supportEmail}";
        $hasFootnote = $content->footnote !== null && $content->footnote !== '';

        // ---- Texto plano ----
        $lines = [$content->greeting, ''];
        foreach ($content->paragraphs as $paragraph) {
            array_push($lines, $paragraph, '');
        }
        if ($content->details !== null) {
            foreach ($content->details as $detail) {
                $lines[] = "{$detail->label}: {$detail->value}";
            }
            $lines[] = '';
        }
        if ($content->cta !== null) {
            array_push($lines, "{$content->cta->label}: {$content->cta->url}", '');
        }
        if ($hasFootnote) {
            array_push($lines, (string) $content->footnote, '');
        }
        array_push($lines, '—', $footer);

        // ---- HTML ----
        $paragraphs = '';
        foreach ($content->paragraphs as $paragraph) {
            $paragraphs .= '<p style="font-size:15px;line-height:1.55;color:'.self::CHARCOAL.';margin:0 0 14px">'.self::escape($paragraph).'</p>';
        }

        $details = '';
        if ($content->details !== null) {
            $rows = '';
            foreach ($content->details as $detail) {
                $rows .= '<tr><td style="padding:6px 0;color:'.self::MUTED.';font-size:14px;width:38%">'.self::escape($detail->label).'</td>'
                    .'<td style="padding:6px 0;font-size:14px;font-weight:600;color:'.self::CHARCOAL.'">'.self::escape($detail->value).'</td></tr>';
            }
            $details = '<table role="presentation" style="width:100%;border-collapse:collapse;margin:16px 0">'.$rows.'</table>';
        }

        $cta = $content->cta === null ? '' : '<p style="margin:24px 0"><a href="'.self::escape($content->cta->url).'" style="background:'.self::GOLD
            .';color:'.self::INK.';padding:12px 22px;border-radius:8px;text-decoration:none;font-weight:700;display:inline-block">'
            .self::escape($content->cta->label).'</a></p>';

        $footnote = $hasFootnote
            ? '<p style="font-size:13px;color:'.self::MUTED.';margin:16px 0 0">'.self::escape((string) $content->footnote).'</p>'
            : '';

        $html = '<!doctype html><html lang="'.$locale->value.'"><body style="margin:0;background:'.self::CREAM.';font-family:Montserrat,Helvetica,Arial,sans-serif">'."\n"
            .'<div style="max-width:560px;margin:0 auto;padding:32px 20px">'."\n"
            .'<div style="background:'.self::INK.';border-radius:12px 12px 0 0;padding:18px 28px;border-bottom:3px solid '.self::GOLD.'">'
            .'<p style="font-size:20px;font-weight:700;color:'.self::GOLD.';margin:0;letter-spacing:0.5px">ChefConnectMX</p></div>'."\n"
            .'<div style="background:#ffffff;border-radius:0 0 12px 12px;padding:28px;border:1px solid #E7E1D3;border-top:0">'."\n"
            .'<p style="font-size:16px;color:'.self::INK.';margin:0 0 16px">'.self::escape($content->greeting).'</p>'."\n"
            .$paragraphs."\n"
            .$details.$cta."\n"
            .$footnote."\n"
            .'</div>'."\n"
            .'<p style="font-size:12px;color:'.self::MUTED.';margin:20px 0 0;text-align:center">'.self::escape($footer).'</p>'."\n"
            .'</div></body></html>';

        return new EmailMessage($to, $content->subject, implode("\n", $lines), $html);
    }

    /**
     * Fecha y hora en hora de México con el formato de `Intl.DateTimeFormat(…, { dateStyle: 'full', timeStyle: 'short' })`:
     * `domingo, 10 de enero de 2027, 12:00 p.m.` (es-MX) y `Sunday, January 10, 2027 at 12:00 PM` (en-US).
     */
    public static function dateTime(DateTimeImmutable $date, Locale $locale): string
    {
        $local = $date->setTimezone(MexicoTime::zone());
        $weekday = self::WEEKDAYS[$locale->value][(int) $local->format('N')];
        $month = self::MONTHS[$locale->value][(int) $local->format('n')];
        $day = (int) $local->format('j');
        $year = $local->format('Y');
        $hour = (int) $local->format('G');
        $hour12 = $hour % 12 === 0 ? 12 : $hour % 12;
        $minutes = $local->format('i');

        return $locale === Locale::Es
            ? sprintf('%s, %d de %s de %s, %d:%s %s', $weekday, $day, $month, $year, $hour12, $minutes, $hour < 12 ? 'a.m.' : 'p.m.')
            : sprintf('%s, %s %d, %s at %d:%s %s', $weekday, $month, $day, $year, $hour12, $minutes, $hour < 12 ? 'AM' : 'PM');
    }

    /** `encodeURIComponent` de JavaScript (deja sin codificar `A-Z a-z 0-9 - _ . ! ~ * ' ( )`). */
    public static function encodeUriComponent(string $value): string
    {
        return strtr(rawurlencode($value), ['%21' => '!', '%2A' => '*', '%27' => "'", '%28' => '(', '%29' => ')']);
    }
}
