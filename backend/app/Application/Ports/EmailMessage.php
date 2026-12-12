<?php

declare(strict_types=1);

namespace App\Application\Ports;

/** Un correo listo para enviar. */
final readonly class EmailMessage
{
    public function __construct(
        public string $to,
        public string $subject,
        public string $text,
        public string $html,
    ) {}
}
