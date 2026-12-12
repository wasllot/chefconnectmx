<?php

declare(strict_types=1);

namespace App\Application\Ports\Cms;

use App\Domain\Seo\SeoEntityType;

/**
 * Una entidad con SEO propio (aliado, zona, ocasión o listado) tal como la necesitan las plantillas: su etiqueta, sus rutas por
 * idioma (sin prefijo) y las variables (`ally_name`, `zone`, `price_from`…).
 */
final readonly class SeoEntity
{
    /**
     * @param  array<string, string>  $paths  Idioma (`es`) → ruta (`/mixologo/ana-lopez`).
     * @param  array<string, string>  $vars
     * @param  ?string  $imagePath  Imagen propia (foto del aliado) en el disco público, si la hay.
     */
    public function __construct(
        public SeoEntityType $type,
        public string $id,
        public string $slug,
        public string $label,
        public array $paths,
        public array $vars,
        public ?string $imagePath = null,
    ) {}
}
