<?php

declare(strict_types=1);

namespace App\Domain\Cms;

/**
 * Catálogo cerrado de bloques del builder (sale de `shared/cms-blocks.json`, el mismo archivo que usa el front): qué `type` de
 * componente se permite, qué campos guardan HTML (texto enriquecido, se sanea) y qué hosts admite el bloque "Incrustar".
 */
final readonly class BlockCatalog
{
    /**
     * @param  list<string>  $types
     * @param  array<string, list<string>>  $richText  Tipo → rutas de campos con HTML (`body`, `items[].answer`).
     * @param  list<string>  $embedHosts
     */
    public function __construct(
        public array $types,
        public array $richText = [],
        public array $embedHosts = [],
    ) {}

    public function allows(string $type): bool
    {
        return in_array($type, $this->types, true);
    }

    /** ¿El campo (`items[].answer`) de este tipo guarda HTML? */
    public function isRichText(string $type, string $fieldPath): bool
    {
        return in_array($fieldPath, $this->richText[$type] ?? [], true);
    }

    /** ¿Se puede incrustar esta URL? Solo `https:` y hosts de la lista (YouTube sin cookies, Google Maps). */
    public function allowsEmbed(string $url): bool
    {
        $parts = parse_url(trim($url));
        if (! is_array($parts) || strtolower($parts['scheme'] ?? '') !== 'https') {
            return false;
        }

        return in_array(strtolower($parts['host'] ?? ''), $this->embedHosts, true);
    }
}
