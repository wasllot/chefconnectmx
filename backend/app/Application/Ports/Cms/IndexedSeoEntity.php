<?php

declare(strict_types=1);

namespace App\Application\Ports\Cms;

use App\Domain\Seo\SeoEntityType;
use DateTimeImmutable;

/**
 * Una entidad pública del catálogo en el índice SEO (`GET /seo/index`): lo que el sitemap necesita para listarla sin pedir
 * su SEO una por una (id para las etiquetas de caché, slug, tipo de aliado, rutas por idioma y fecha real de cambio).
 */
final readonly class IndexedSeoEntity
{
    /** @param  array<string, string>  $paths  Idioma (`es`) → ruta sin prefijo (`/mixologo/ana-lopez`). */
    public function __construct(
        public SeoEntityType $type,
        public string $id,
        public string $slug,
        public ?string $allyType,
        public array $paths,
        public ?DateTimeImmutable $updatedAt,
    ) {}
}
