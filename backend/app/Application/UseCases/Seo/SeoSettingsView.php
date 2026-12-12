<?php

declare(strict_types=1);

namespace App\Application\UseCases\Seo;

use App\Domain\Cms\Media\MediaAsset;
use App\Domain\Seo\SeoSettings;

/** Ajustes SEO públicos con sus imágenes ya resueltas (imagen por defecto para compartir y logotipo de la organización). */
final readonly class SeoSettingsView
{
    public function __construct(
        public SeoSettings $settings,
        public ?MediaAsset $defaultOgImage,
        public ?MediaAsset $logo,
    ) {}
}
