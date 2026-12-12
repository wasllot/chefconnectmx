<?php

declare(strict_types=1);

namespace App\Application\UseCases\Identity;

use App\Domain\Shared\Locale;

final readonly class RequestPasswordResetInput
{
    public function __construct(
        public string $email,
        /** Idioma de la interfaz desde la que se pidió: el del correo y el de la página a la que lleva el enlace. */
        public Locale $locale,
    ) {}
}
