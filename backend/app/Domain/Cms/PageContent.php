<?php

declare(strict_types=1);

namespace App\Domain\Cms;

use App\Domain\Shared\Text;
use stdClass;

/**
 * Sobre del contenido de una página (docs/research/03 §6.4): `{ schema, puck: { root, content, zones }, editor }`. `puck` es
 * exactamente el `Data` de Puck. Los medios se guardan por `mediaId` (la API resuelve ruta, `alt` y derivados al leer).
 *
 * Inmutable. Construirlo no valida: para contenido que llega de fuera usa `ContentValidator::validatePage`.
 */
final readonly class PageContent
{
    /** @param  array<string, mixed>  $envelope */
    private function __construct(public array $envelope) {}

    /**
     * Sobre a partir de un arreglo (de la base de datos o ya validado): completa las claves que falten.
     *
     * @param  array<mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $puck = is_array($data['puck'] ?? null) ? $data['puck'] : [];
        $root = is_array($puck['root'] ?? null) ? $puck['root'] : [];
        $root['props'] = is_array($root['props'] ?? null) ? $root['props'] : [];

        return new self([
            'schema' => is_int($data['schema'] ?? null) ? $data['schema'] : ContentValidator::SCHEMA_VERSION,
            'puck' => [
                'root' => $root,
                'content' => is_array($puck['content'] ?? null) ? array_values($puck['content']) : [],
                'zones' => is_array($puck['zones'] ?? null) ? $puck['zones'] : [],
            ],
            'editor' => is_array($data['editor'] ?? null) ? $data['editor'] : [],
        ]);
    }

    /** Página vacía con su título en las propiedades raíz. */
    public static function blank(string $title, string $puckVersion): self
    {
        return self::fromArray([
            'schema' => ContentValidator::SCHEMA_VERSION,
            'puck' => ['root' => ['props' => ['title' => $title]], 'content' => [], 'zones' => []],
            'editor' => ['puck' => $puckVersion],
        ]);
    }

    /**
     * ¿Es una lista de bloques de Puck (un *slot*)? Cada elemento tiene `type` (texto) y `props`.
     *
     * @param  array<mixed>  $list
     */
    public static function isSlot(array $list): bool
    {
        foreach ($list as $item) {
            if (! is_array($item) || ! is_string($item['type'] ?? null) || ! array_key_exists('props', $item)) {
                return false;
            }
        }

        return true;
    }

    public function schema(): int
    {
        return is_int($this->envelope['schema']) ? $this->envelope['schema'] : ContentValidator::SCHEMA_VERSION;
    }

    /**
     * El sobre listo para `json_encode`: los objetos vacíos (`zones`, `root.props`, `editor`) salen como `{}` y no como `[]`.
     *
     * @return array<string, mixed>
     */
    public function forJson(): array
    {
        $puck = $this->puck();
        $root = is_array($puck['root'] ?? null) ? $puck['root'] : [];
        $root['props'] = self::objectOrEmpty($root['props'] ?? []);

        return [
            'schema' => $this->schema(),
            'puck' => [
                'root' => $root,
                'content' => $puck['content'] ?? [],
                'zones' => self::objectOrEmpty($puck['zones'] ?? []),
            ],
            'editor' => self::objectOrEmpty($this->envelope['editor'] ?? []),
        ];
    }

    public function toJson(): string
    {
        return (string) json_encode($this->forJson(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
    }

    /** Huella del contenido: evita guardar dos versiones idénticas seguidas. */
    public function sha1(): string
    {
        return sha1($this->toJson());
    }

    /** Título de las propiedades raíz (`puck.root.props.title`), o vacío. */
    public function title(): string
    {
        $root = $this->puck()['root'] ?? [];
        $props = is_array($root) && is_array($root['props'] ?? null) ? $root['props'] : [];

        return is_string($props['title'] ?? null) ? Text::trim($props['title']) : '';
    }

    /**
     * Aplica `$fn` a cada texto del contenido (propiedades raíz, bloques, slots y zonas) y devuelve el contenido nuevo.
     *
     * @param  callable(string, StringSite): string  $fn
     */
    public function mapStrings(callable $fn): self
    {
        $envelope = $this->envelope;
        $puck = $this->puck();
        $root = is_array($puck['root'] ?? null) ? $puck['root'] : [];
        $root['props'] = self::mapProps(is_array($root['props'] ?? null) ? $root['props'] : [], 'root', '', 'puck.root.props', $fn);
        $puck['root'] = $root;
        $puck['content'] = self::mapComponents(is_array($puck['content'] ?? null) ? $puck['content'] : [], 'puck.content', $fn);
        $zones = [];
        foreach (is_array($puck['zones'] ?? null) ? $puck['zones'] : [] as $key => $list) {
            $zones[$key] = is_array($list) ? self::mapComponents($list, "puck.zones.{$key}", $fn) : $list;
        }
        $puck['zones'] = $zones;
        $envelope['puck'] = $puck;

        return new self($envelope);
    }

    /**
     * Todos los textos con su ubicación, en orden de lectura.
     *
     * @return list<array{site: StringSite, value: string}>
     */
    public function strings(): array
    {
        $found = [];
        $this->mapStrings(static function (string $value, StringSite $site) use (&$found): string {
            $found[] = ['site' => $site, 'value' => $value];

            return $value;
        });

        return $found;
    }

    /** Palabras de la prosa del contenido (sin HTML, sin valores técnicos). */
    public function wordCount(): int
    {
        $count = 0;
        foreach ($this->strings() as ['site' => $site, 'value' => $value]) {
            if (ContentText::isProse($site->key, $value)) {
                $count += count(Text::words(ContentText::plain($value)));
            }
        }

        return $count;
    }

    /**
     * Bloques de primer nivel (`puck.content`).
     *
     * @return list<mixed>
     */
    public function components(): array
    {
        $content = $this->puck()['content'] ?? [];

        return is_array($content) ? array_values($content) : [];
    }

    /**
     * Medios referidos por `mediaId` en cualquier parte del contenido (sin repetir).
     *
     * @return list<string>
     */
    public function mediaIds(): array
    {
        return self::valuesOf($this->puck(), 'mediaId');
    }

    /**
     * Bloques reutilizables referidos por `blockId`.
     *
     * @return list<string>
     */
    public function blockIds(): array
    {
        return self::valuesOf($this->puck(), 'blockId');
    }

    /**
     * Valores de texto no vacíos de la clave `$key` en cualquier nivel de un árbol JSON (sin repetir, en orden de aparición).
     *
     * @param  array<mixed>  $tree
     * @return list<string>
     */
    public static function valuesOf(array $tree, string $key): array
    {
        $found = [];
        $walk = static function (array $node) use (&$walk, &$found, $key): void {
            if (is_string($node[$key] ?? null) && $node[$key] !== '') {
                $found[$node[$key]] = true;
            }
            foreach ($node as $child) {
                if (is_array($child)) {
                    $walk($child);
                }
            }
        };
        $walk($tree);

        return array_map('strval', array_keys($found));
    }

    /**
     * Enlaces del contenido: propiedades de enlace (`href`, `url`, `link`, `…Href`…; no las de imagen) y `<a>` del HTML.
     *
     * @return list<ContentLink>
     */
    public function links(): array
    {
        $links = [];
        foreach ($this->strings() as ['site' => $site, 'value' => $value]) {
            if (UrlRules::isUrlKey($site->key)) {
                if (trim($value) !== '' && ! UrlRules::isSourceKey($site->key) && $site->blockType !== 'Embed') {
                    $links[] = new ContentLink(trim($value));
                }
            } elseif (str_contains($value, '<a')) {
                array_push($links, ...ContentText::anchors($value));
            }
        }

        return $links;
    }

    /** Resumen para la meta descripción por defecto: el primer párrafo de prosa de los bloques, recortado a `$max`. */
    public function excerpt(int $max = 160): string
    {
        $fallback = '';
        foreach ($this->strings() as ['site' => $site, 'value' => $value]) {
            if ($site->blockType === 'root' || ! ContentText::isProse($site->key, $value)) {
                continue;
            }
            $text = ContentText::plain($value);
            if (count(Text::words($text)) >= 8) {
                return ContentText::truncate($text, $max);
            }
            if ($fallback === '' && $text !== '') {
                $fallback = $text;
            }
        }

        return ContentText::truncate($fallback, $max);
    }

    /** @return array<mixed> */
    private function puck(): array
    {
        return is_array($this->envelope['puck'] ?? null) ? $this->envelope['puck'] : [];
    }

    /**
     * @param  array<mixed>  $list
     * @param  callable(string, StringSite): string  $fn
     * @return array<mixed>
     */
    private static function mapComponents(array $list, string $path, callable $fn): array
    {
        $out = [];
        foreach ($list as $i => $node) {
            if (is_array($node) && is_string($node['type'] ?? null)) {
                $props = is_array($node['props'] ?? null) ? $node['props'] : [];
                $node['props'] = self::mapProps($props, $node['type'], '', "{$path}[{$i}].props", $fn);
            }
            $out[$i] = $node;
        }

        return $out;
    }

    /**
     * @param  array<mixed>  $props
     * @param  callable(string, StringSite): string  $fn
     * @return array<mixed>
     */
    private static function mapProps(array $props, string $type, string $fieldPath, string $path, callable $fn): array
    {
        foreach ($props as $key => $value) {
            $key = (string) $key;
            $props[$key] = self::mapValue($value, $type, $fieldPath === '' ? $key : "{$fieldPath}.{$key}", $key, "{$path}.{$key}", $fn);
        }

        return $props;
    }

    /** @param  callable(string, StringSite): string  $fn */
    private static function mapValue(mixed $value, string $type, string $fieldPath, string $key, string $path, callable $fn): mixed
    {
        if (is_string($value)) {
            return $fn($value, new StringSite($key, $type, $fieldPath, $path));
        }
        if (! is_array($value)) {
            return $value;
        }
        if (array_is_list($value)) {
            if ($value !== [] && self::isSlot($value)) {
                return self::mapComponents($value, $path, $fn);
            }
            $out = [];
            foreach ($value as $i => $item) {
                $out[] = self::mapValue($item, $type, "{$fieldPath}[]", $key, "{$path}[{$i}]", $fn);
            }

            return $out;
        }
        $out = [];
        foreach ($value as $childKey => $child) {
            $childKey = (string) $childKey;
            $out[$childKey] = self::mapValue($child, $type, "{$fieldPath}.{$childKey}", $childKey, "{$path}.{$childKey}", $fn);
        }

        return $out;
    }

    private static function objectOrEmpty(mixed $value): mixed
    {
        return $value === [] || $value === null ? new stdClass : $value;
    }
}
