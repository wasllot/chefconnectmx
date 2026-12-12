<?php

declare(strict_types=1);

namespace App\Application\UseCases\Cms;

/**
 * Lo que hay en una ruta pública: una página publicada o una redirección (`{ to, status }`; `to` vacío con 410/451). Si no hay
 * ninguna de las dos el caso de uso responde `not_found`.
 */
final readonly class PageResolution
{
    private function __construct(
        public ?ResolvedPage $page,
        public ?string $redirectTo,
        public ?int $redirectStatus,
    ) {}

    public static function page(ResolvedPage $page): self
    {
        return new self($page, null, null);
    }

    public static function redirect(string $to, int $status): self
    {
        return new self(null, $to, $status);
    }
}
