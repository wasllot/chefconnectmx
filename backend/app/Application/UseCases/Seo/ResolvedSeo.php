<?php

declare(strict_types=1);

namespace App\Application\UseCases\Seo;

use App\Domain\Seo\ComposedSeo;
use App\Domain\Shared\Locale;

/**
 * SEO listo para `generateMetadata` de Next (§6.10): título, descripción, canonical, robots, Open Graph, Twitter, alternativas
 * (hreflang) y el tipo de schema con sus ajustes (el JSON-LD lo arma el front con `jsonLd()`).
 */
final readonly class ResolvedSeo
{
    /** @param  list<SeoAlternate>  $alternates  Solo idiomas publicados, incluido el propio. */
    public function __construct(
        public Locale $locale,
        public ComposedSeo $composed,
        public ?SeoImage $image,
        public array $alternates,
        public string $siteName,
        /** `website` o `profile` (perfil de aliado). */
        public string $ogType,
    ) {}
}
