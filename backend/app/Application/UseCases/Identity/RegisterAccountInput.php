<?php

declare(strict_types=1);

namespace App\Application\UseCases\Identity;

use App\Domain\Shared\Locale;

/**
 * Registro de un comensal (`SignUpInput` del TS sin las versiones legales: las pone la API con `IdentitySettings`).
 * Al enviar el formulario la persona acepta los T&C y el Aviso de Privacidad vigentes.
 */
final readonly class RegisterAccountInput
{
    public function __construct(
        public string $fullName,
        public string $email,
        public string $phone,
        public string $password,
        public Locale $locale,
    ) {}
}
