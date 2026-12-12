<?php

declare(strict_types=1);

namespace App\Application\UseCases\Identity;

/**
 * Ajustes de cuentas que vienen de la configuración (`config/chefconnect.php`); los arma `CatalogIdentityServiceProvider`
 * (la capa de aplicación no lee la configuración).
 */
final readonly class IdentitySettings
{
    public function __construct(
        /** Versión vigente de los Términos y Condiciones (se guarda al registrarse, RF-21). */
        public string $termsVersion,
        /** Versión vigente del Aviso de Privacidad. */
        public string $privacyVersion,
        /** Si es true no se abre sesión hasta confirmar el correo con el enlace que se envía. */
        public bool $requireEmailVerification,
        /** Vida de los enlaces de un solo uso del correo. */
        public int $emailLinkTtlMinutes,
        /** URL del front, sin barra final: los enlaces del correo apuntan a `{frontendUrl}/auth/callback`. */
        public string $frontendUrl,
    ) {}
}
