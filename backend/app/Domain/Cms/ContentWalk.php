<?php

declare(strict_types=1);

namespace App\Domain\Cms;

/**
 * Un recorrido de validación del contenido (estado de una sola llamada de `ContentValidator`): cuenta bloques, mide la
 * profundidad (los slots y las zonas anidan bloques) y revisa tipos, URLs y longitudes de cada texto.
 */
final class ContentWalk
{
    /** @var list<ContentIssue> */
    public array $issues = [];

    public int $nodes = 0;

    /** @var array<string, int> id del bloque → profundidad (para las zonas `padre:zona`) */
    private array $depthById = ['root' => 0];

    private bool $nodeLimitReported = false;

    public function __construct(
        private readonly BlockCatalog $catalog,
        private readonly ContentLimits $limits,
    ) {}

    public function components(mixed $list, string $path, int $depth): void
    {
        if (! is_array($list) || ! array_is_list($list)) {
            $this->issue($path, 'not_a_list', 'Debe ser una lista de bloques');

            return;
        }
        foreach ($list as $i => $node) {
            $this->component($node, "{$path}[{$i}]", $depth);
        }
    }

    /**
     * Zonas de Puck (`"<idDelPadre>:<zona>": [bloques]`): su profundidad es la del bloque padre + 1. Si el padre no existe (zona
     * huérfana, Puck la ignora) se valida igual, como hija directa del contenido.
     *
     * @param  array<mixed>  $zones
     */
    public function zones(array $zones, string $path): void
    {
        $pending = $zones;
        while ($pending !== []) {
            $progress = false;
            foreach ($pending as $key => $list) {
                $parent = explode(':', (string) $key, 2)[0];
                if (isset($this->depthById[$parent])) {
                    $this->components($list, "{$path}.{$key}", $this->depthById[$parent] + 1);
                    unset($pending[$key]);
                    $progress = true;
                }
            }
            if (! $progress) {
                break;
            }
        }
        foreach ($pending as $key => $list) {
            $this->components($list, "{$path}.{$key}", 2);
        }
    }

    /** @param  array<mixed>  $props */
    public function props(array $props, string $path, string $type, string $fieldPath, int $depth, int $jsonDepth): void
    {
        foreach ($props as $key => $value) {
            $key = (string) $key;
            $this->value($value, "{$path}.{$key}", $type, $fieldPath === '' ? $key : "{$fieldPath}.{$key}", $key, $depth, $jsonDepth);
        }
    }

    private function component(mixed $node, string $path, int $depth): void
    {
        $this->nodes++;
        if ($this->nodes > $this->limits->maxNodes) {
            if (! $this->nodeLimitReported) {
                $this->nodeLimitReported = true;
                $this->issue('puck', 'too_many_blocks', "La página no puede tener más de {$this->limits->maxNodes} bloques");
            }

            return;
        }
        if ($depth > $this->limits->maxDepth) {
            $this->issue($path, 'too_deep', "Los bloques no pueden anidarse más de {$this->limits->maxDepth} niveles");

            return;
        }
        if (! is_array($node) || ! is_string($node['type'] ?? null)) {
            $this->issue($path, 'invalid_block', 'Cada bloque necesita un tipo');

            return;
        }

        $type = $node['type'];
        if (! $this->catalog->allows($type)) {
            $this->issue("{$path}.type", 'type_not_allowed', "Tipo de bloque no permitido: {$type}");

            return;
        }

        $props = $node['props'] ?? [];
        if (! is_array($props) || ($props !== [] && array_is_list($props))) {
            $this->issue("{$path}.props", 'invalid_props', 'Las propiedades del bloque deben ser un objeto');

            return;
        }
        if (is_string($props['id'] ?? null)) {
            $this->depthById[$props['id']] = $depth;
        }

        $this->props($props, "{$path}.props", $type, '', $depth, 1);
    }

    private function value(mixed $value, string $path, string $type, string $fieldPath, string $key, int $depth, int $jsonDepth): void
    {
        if (is_string($value)) {
            $this->string($value, $path, $type, $fieldPath, $key);

            return;
        }
        if (! is_array($value)) {
            return;
        }
        if ($jsonDepth > $this->limits->maxJsonDepth) {
            $this->issue($path, 'too_deep', 'Las propiedades están anidadas demasiado');

            return;
        }
        if (array_is_list($value)) {
            if ($value !== [] && PageContent::isSlot($value)) {
                $this->components($value, $path, $depth + 1);

                return;
            }
            foreach ($value as $i => $item) {
                $this->value($item, "{$path}[{$i}]", $type, "{$fieldPath}[]", $key, $depth, $jsonDepth + 1);
            }

            return;
        }
        foreach ($value as $childKey => $child) {
            $childKey = (string) $childKey;
            $this->value($child, "{$path}.{$childKey}", $type, "{$fieldPath}.{$childKey}", $childKey, $depth, $jsonDepth + 1);
        }
    }

    private function string(string $value, string $path, string $type, string $fieldPath, string $key): void
    {
        $richText = $this->catalog->isRichText($type, $fieldPath);
        $max = $richText ? $this->limits->maxRichTextLength : $this->limits->maxStringLength;
        if (mb_strlen($value) > $max) {
            $this->issue($path, 'too_long', "El texto no puede pasar de {$max} caracteres");

            return;
        }
        // El HTML del texto enriquecido no se rechaza: se sanea al guardar (enlaces peligrosos incluidos).
        if ($richText) {
            return;
        }
        if (UrlRules::hasDangerousScheme($value)) {
            $this->issue($path, 'unsafe_url', 'El contenido no puede llevar enlaces javascript:, data:, vbscript: ni file:');

            return;
        }
        if (! UrlRules::isUrlKey($key) || trim($value) === '') {
            return;
        }
        if (! UrlRules::isSafe($value)) {
            $this->issue($path, 'unsafe_url', 'Solo se permiten enlaces https:, mailto:, tel: o rutas del sitio');
        } elseif ($type === 'Embed' && ! $this->catalog->allowsEmbed($value)) {
            $this->issue($path, 'embed_not_allowed', 'Solo se puede incrustar YouTube (sin cookies) o Google Maps por https');
        }
    }

    private function issue(string $path, string $rule, string $message): void
    {
        $this->issues[] = new ContentIssue($path, $rule, $message);
    }
}
