<?php

declare(strict_types=1);

namespace App\Application\Ports\Cms;

use App\Domain\Seo\SeoSettings;
use DateTimeImmutable;

/** Ajustes SEO del sitio (lo no guardado sale con el valor de fábrica). */
interface SeoSettingsRepository
{
    public function load(): SeoSettings;

    public function save(SeoSettings $settings, ?string $actorId, DateTimeImmutable $now): void;
}
