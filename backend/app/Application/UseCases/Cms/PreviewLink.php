<?php

declare(strict_types=1);

namespace App\Application\UseCases\Cms;

use DateTimeImmutable;

/**
 * Enlace de vista previa: `url` abre `{FRONTEND_URL}/api/draft?token=…` (el front valida el token con `GET /cms/pages/preview`,
 * activa Draft Mode y redirige a `path`).
 */
final readonly class PreviewLink
{
    public function __construct(
        public string $url,
        public string $token,
        public string $path,
        public DateTimeImmutable $expiresAt,
    ) {}
}
