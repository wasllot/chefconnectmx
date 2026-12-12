<?php

declare(strict_types=1);

namespace App\Application\Ports;

use App\Domain\Shared\Locale;

/** Destinatario de un aviso: la persona, su correo y el idioma en que se le escribe. */
final readonly class Recipient
{
    public function __construct(
        public string $name,
        public string $email,
        public Locale $locale,
    ) {}
}
