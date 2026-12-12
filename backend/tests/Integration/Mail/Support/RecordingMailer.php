<?php

declare(strict_types=1);

namespace Tests\Integration\Mail\Support;

use App\Application\Ports\EmailMessage;
use App\Application\Ports\Mailer;
use RuntimeException;

/** Correo en memoria: guarda lo que se "envió". Puede fallar para ciertos destinatarios. */
final class RecordingMailer implements Mailer
{
    /** @var list<EmailMessage> */
    public array $sent = [];

    /** @param  list<string>  $failFor  Destinatarios con los que el envío lanza. */
    public function __construct(private readonly array $failFor = []) {}

    public function send(EmailMessage $message): void
    {
        if (in_array($message->to, $this->failFor, true)) {
            throw new RuntimeException("SMTP caído para {$message->to}");
        }
        $this->sent[] = $message;
    }

    public function to(string $address): EmailMessage
    {
        foreach ($this->sent as $message) {
            if ($message->to === $address) {
                return $message;
            }
        }

        throw new RuntimeException("No se envió ningún correo a {$address}");
    }
}
