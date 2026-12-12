<?php

declare(strict_types=1);

namespace App\Infrastructure\Mail;

use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Message;
use Symfony\Component\Mime\MessageConverter;

/**
 * Transporte de correo `outbox` (SOLO desarrollo, `MAIL_MAILER=outbox`): no envía nada; guarda cada correo en la bandeja
 * `outbox_messages`, que se consulta en `GET /api/v1/dev/outbox`. Lo registra `BookingServiceProvider::boot()`.
 */
final class OutboxTransport extends AbstractTransport
{
    public function __construct(private readonly Outbox $outbox)
    {
        parent::__construct();
    }

    protected function doSend(SentMessage $message): void
    {
        $original = $message->getOriginalMessage();
        if (! $original instanceof Message) {
            // Mensaje crudo (no lo produce esta aplicación): se guarda tal cual para no perderlo.
            $this->outbox->store(
                to: implode(', ', array_map(static fn (Address $address): string => $address->getAddress(), $message->getEnvelope()->getRecipients())),
                subject: '',
                text: $original->toString(),
                html: '',
            );

            return;
        }
        $email = MessageConverter::toEmail($original);

        $this->outbox->store(
            to: implode(', ', array_map(static fn (Address $address): string => $address->getAddress(), $email->getTo())),
            subject: (string) $email->getSubject(),
            text: self::body($email->getTextBody()),
            html: self::body($email->getHtmlBody()),
        );
    }

    public function __toString(): string
    {
        return 'outbox://';
    }

    /** @param  resource|string|null  $body */
    private static function body(mixed $body): string
    {
        if (is_resource($body)) {
            return (string) stream_get_contents($body);
        }

        return (string) $body;
    }
}
