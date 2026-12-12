<?php

declare(strict_types=1);

namespace Tests\Support\Fakes;

use App\Application\Ports\EmailMessage;
use App\Application\Ports\Mailer;
use RuntimeException;

/** Correo en memoria: guarda cada mensaje "enviado". Con `fail = true` simula el SMTP caído. */
final class RecordingMailer implements Mailer
{
    /** @var list<EmailMessage> */
    public array $sent = [];

    public bool $fail = false;

    public function send(EmailMessage $message): void
    {
        if ($this->fail) {
            throw new RuntimeException('correo caído');
        }
        $this->sent[] = $message;
    }

    /** @return list<EmailMessage> */
    public function to(string $email): array
    {
        return array_values(array_filter($this->sent, static fn (EmailMessage $m): bool => strcasecmp($m->to, $email) === 0));
    }
}
