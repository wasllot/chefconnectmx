<?php

declare(strict_types=1);

namespace App\Application\Ports\Cms;

use App\Domain\Seo\SeoEntityType;
use App\Domain\Seo\SeoTemplateSet;
use App\Domain\Shared\Locale;

/** Plantillas SEO por tipo e idioma. */
interface SeoTemplateRepository
{
    public function find(SeoEntityType $type, Locale $locale): ?SeoTemplateSet;

    /** Inserta o reemplaza. */
    public function save(SeoTemplateSet $template): void;
}
