<?php

declare(strict_types=1);

namespace App\Application\UseCases\Identity;

/** Resultado del registro: o hay que confirmar el correo (sin sesión), o la sesión ya quedó abierta. */
final readonly class Registration
{
    public function __construct(
        public bool $needsEmailVerification,
        public ?AuthSession $session,
    ) {}
}
