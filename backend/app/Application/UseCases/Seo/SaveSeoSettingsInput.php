<?php

declare(strict_types=1);

namespace App\Application\UseCases\Seo;

use App\Application\Actor;

/** `PUT /admin/seo/settings` (solo administrador): las claves a cambiar (`siteName`, `separator`, `organization`…). */
final readonly class SaveSeoSettingsInput
{
    /** @param  array<string, mixed>  $changes */
    public function __construct(
        public Actor $actor,
        public array $changes,
    ) {}
}
