<?php

declare(strict_types=1);

namespace App\Application\UseCases\Seo;

use App\Application\Ports\Cms\MediaRepository;
use App\Application\Ports\Cms\SeoSettingsRepository;

/** `GET /seo/settings`: ajustes del sitio para `robots.ts`, `Organization` y verificaciones de buscadores. */
final class GetSeoSettings
{
    public function __construct(
        private readonly SeoSettingsRepository $settings,
        private readonly MediaRepository $media,
    ) {}

    public function execute(): SeoSettingsView
    {
        $settings = $this->settings->load();
        $assets = $this->media->findMany(array_values(array_filter([$settings->defaultOgImageMediaId, $settings->organization['logoMediaId']], 'is_string')));

        return new SeoSettingsView(
            $settings,
            $settings->defaultOgImageMediaId === null ? null : ($assets[$settings->defaultOgImageMediaId] ?? null),
            $settings->organization['logoMediaId'] === null ? null : ($assets[$settings->organization['logoMediaId']] ?? null),
        );
    }
}
