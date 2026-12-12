<?php

declare(strict_types=1);

namespace App\Domain\Seo;

/** Metadatos ya resueltos (metadatos propios sobre la plantilla, variables sustituidas). */
final readonly class ComposedSeo
{
    /** @param  array<string, mixed>  $schemaOverrides */
    public function __construct(
        public string $title,
        public string $description,
        public string $ogTitle,
        public string $ogDescription,
        public string $canonical,
        public bool $robotsIndex,
        public bool $robotsFollow,
        public RobotsAdvanced $robotsAdvanced,
        public TwitterCard $twitterCard,
        public ?string $schemaType,
        public array $schemaOverrides,
        public ?string $breadcrumbTitle,
        public bool $sitemapInclude,
        public ?string $focusKeyphrase,
        public bool $cornerstone,
        public ?string $ogImageMediaId,
    ) {}

    /** Contenido de la etiqueta `robots`: `index, follow, max-image-preview:large`. */
    public function robotsContent(): string
    {
        return implode(', ', [
            $this->robotsIndex ? 'index' : 'noindex',
            $this->robotsFollow ? 'follow' : 'nofollow',
            ...$this->robotsAdvanced->directives(),
        ]);
    }
}
