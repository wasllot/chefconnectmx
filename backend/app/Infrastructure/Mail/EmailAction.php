<?php

declare(strict_types=1);

namespace App\Infrastructure\Mail;

/** El botón principal del correo (`cta` del TS): texto y enlace. */
final readonly class EmailAction
{
    public function __construct(
        public string $label,
        public string $url,
    ) {}
}
