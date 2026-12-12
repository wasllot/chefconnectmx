<?php

declare(strict_types=1);

namespace App\Infrastructure\Mail;

use App\Application\Ports\EmailMessage;
use Illuminate\Mail\Mailable;
use Illuminate\Support\HtmlString;

/**
 * Un `EmailMessage` ya armado (asunto, texto y HTML) como `Mailable` de Laravel. No usa vistas de Blade: el contenido lo renderiza
 * `EmailTemplate`. Lo entrega `EmailDeliveryStore` (trabajo `DeliverEmail`) con `->to(…)->send(…)`; el remitente es el global de
 * `config('mail.from')`. `$tries`/`$backoff` solo aplican si alguien lo encola directo (la bandeja de salida lleva sus reintentos).
 */
final class OutgoingEmail extends Mailable
{
    /** Intentos del trabajo en la cola antes de darlo por fallido (queda en `failed_jobs`). */
    public int $tries = 3;

    /**
     * Espera entre intentos, en segundos (el planificador procesa la cola cada minuto).
     *
     * @var list<int>
     */
    public array $backoff = [60, 300];

    public string $textBody;

    public string $htmlBody;

    public function __construct(EmailMessage $message)
    {
        $this->subject($message->subject);
        $this->textBody = $message->text;
        $this->htmlBody = $message->html;
    }

    /**
     * Las dos versiones van tal cual, sin vistas (`HtmlString` hace que Laravel no las pase por Blade).
     *
     * @return array{html: HtmlString, text: HtmlString}
     */
    protected function buildView(): array
    {
        return [
            'html' => new HtmlString($this->htmlBody),
            'text' => new HtmlString($this->textBody),
        ];
    }
}
