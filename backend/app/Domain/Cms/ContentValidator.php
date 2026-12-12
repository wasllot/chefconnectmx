<?php

declare(strict_types=1);

namespace App\Domain\Cms;

use App\Domain\Shared\Err;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\Result;

/**
 * Valida el contenido del builder en el servidor (defensa en profundidad, docs/research/03 §6.4 y §6.8: un editor con token
 * podría saltarse el BFF). El sobre de una página es:
 *
 *     { "schema": 1, "puck": { "root": { "props": {…} }, "content": [ bloques ], "zones": { "id:zona": [ bloques ] } }, "editor": {…} }
 *
 * Reglas: JSON ≤ 512 KB, bloques anidados ≤ 8 niveles, ≤ 600 bloques, cada `type` en el catálogo, URLs solo https:/mailto:/tel:
 * o relativas, "Incrustar" solo de hosts permitidos y longitudes máximas de texto. Un fallo es `validation_failed` con
 * `details.issues` (`path`, `rule`, `message`, hasta 20) y `details.fields.content`.
 */
final class ContentValidator
{
    public const SCHEMA_VERSION = 1;

    /** Tamaño máximo del JSON de un global (encabezado, pie, aviso, contacto). */
    public const GLOBAL_MAX_BYTES = 65536;

    private const MAX_REPORTED_ISSUES = 20;

    public function __construct(
        private readonly BlockCatalog $catalog,
        private readonly ContentLimits $limits = new ContentLimits,
    ) {}

    public function limits(): ContentLimits
    {
        return $this->limits;
    }

    /** @return Result<PageContent> */
    public function validatePage(mixed $content): Result
    {
        if (! self::isObject($content)) {
            return self::fail([new ContentIssue('content', 'invalid_envelope', 'El contenido debe ser un objeto { schema, puck, editor }')]);
        }
        /** @var array<string, mixed> $content */
        $bytes = self::byteSize($content);
        if ($bytes > $this->limits->maxBytes) {
            return self::fail([new ContentIssue('content', 'too_large', 'El contenido no puede pasar de '.intdiv($this->limits->maxBytes, 1024).' KB')], ['bytes' => $bytes]);
        }

        $issues = [];
        foreach (array_keys($content) as $key) {
            if (! in_array($key, ['schema', 'puck', 'editor'], true)) {
                $issues[] = new ContentIssue((string) $key, 'unknown_key', "Clave no permitida en el contenido: {$key}");
            }
        }
        if (($content['schema'] ?? null) !== self::SCHEMA_VERSION) {
            $issues[] = new ContentIssue('schema', 'unsupported_schema', 'Versión del contenido no soportada (se espera schema = '.self::SCHEMA_VERSION.')');
        }
        $editor = $content['editor'] ?? [];
        if (! self::isObject($editor)) {
            $issues[] = new ContentIssue('editor', 'invalid_envelope', '"editor" debe ser un objeto');
        }
        $puck = $content['puck'] ?? null;
        if (! self::isObject($puck)) {
            $issues[] = new ContentIssue('puck', 'invalid_envelope', '"puck" debe ser un objeto { root, content, zones }');

            return self::fail($issues);
        }
        foreach (array_keys($puck) as $key) {
            if (! in_array($key, ['root', 'content', 'zones'], true)) {
                $issues[] = new ContentIssue("puck.{$key}", 'unknown_key', "Clave no permitida en puck: {$key}");
            }
        }
        $root = $puck['root'] ?? [];
        $rootProps = is_array($root) ? ($root['props'] ?? []) : null;
        if (! self::isObject($root) || ! self::isObject($rootProps)) {
            $issues[] = new ContentIssue('puck.root', 'invalid_envelope', '"puck.root.props" debe ser un objeto');
        }
        $zones = $puck['zones'] ?? [];
        if (! self::isObject($zones)) {
            $issues[] = new ContentIssue('puck.zones', 'invalid_envelope', '"puck.zones" debe ser un objeto');
        }
        if ($issues !== [] || ! is_array($root) || ! is_array($rootProps) || ! is_array($zones) || ! is_array($editor)) {
            return self::fail($issues);
        }

        $walk = new ContentWalk($this->catalog, $this->limits);
        $walk->props($rootProps, 'puck.root.props', 'root', '', 0, 1);
        $walk->components($puck['content'] ?? [], 'puck.content', 1);
        $walk->zones($zones, 'puck.zones');
        if ($walk->issues !== []) {
            return self::fail($walk->issues);
        }

        $root['props'] = $rootProps;

        return Result::ok(PageContent::fromArray([
            'schema' => self::SCHEMA_VERSION,
            'puck' => ['root' => $root, 'content' => $puck['content'] ?? [], 'zones' => $zones],
            'editor' => $editor,
        ]));
    }

    /**
     * Contenido de un bloque reutilizable: una lista no vacía de componentes de Puck.
     *
     * @return Result<list<array<string, mixed>>>
     */
    public function validateComponents(mixed $components): Result
    {
        if (! is_array($components) || ! array_is_list($components) || $components === []) {
            return self::fail([new ContentIssue('content', 'invalid_envelope', 'El bloque debe ser una lista con al menos un componente')]);
        }
        if (self::byteSize($components) > $this->limits->maxBytes) {
            return self::fail([new ContentIssue('content', 'too_large', 'El bloque es demasiado grande')]);
        }

        $walk = new ContentWalk($this->catalog, $this->limits);
        $walk->components($components, 'content', 1);
        if ($walk->issues !== []) {
            return self::fail($walk->issues);
        }

        /** @var list<array<string, mixed>> $components */
        return Result::ok($components);
    }

    /**
     * Contenido de un global (formulario estructurado, no lienzo): un objeto de ≤ 64 KB con las mismas reglas de URL y texto.
     *
     * @return Result<array<string, mixed>>
     */
    public function validateGlobal(GlobalKey $key, mixed $data): Result
    {
        if (! self::isObject($data)) {
            return self::fail([new ContentIssue($key->value, 'invalid_envelope', 'El contenido del global debe ser un objeto')]);
        }
        /** @var array<string, mixed> $data */
        if (self::byteSize($data) > self::GLOBAL_MAX_BYTES) {
            return self::fail([new ContentIssue($key->value, 'too_large', 'El global no puede pasar de 64 KB')]);
        }

        $walk = new ContentWalk($this->catalog, $this->limits);
        $walk->props($data, $key->value, 'global:'.$key->value, '', 0, 1);
        if ($walk->issues !== []) {
            return self::fail($walk->issues);
        }

        return Result::ok($data);
    }

    /**
     * ¿Es un objeto JSON? (`{}` decodificado con `assoc = true` es `[]`, así que la lista vacía también cuenta).
     *
     * @phpstan-assert-if-true array<mixed> $value
     */
    public static function isObject(mixed $value): bool
    {
        return is_array($value) && ($value === [] || ! array_is_list($value));
    }

    /** @param  array<mixed>  $value */
    private static function byteSize(array $value): int
    {
        $json = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);

        return $json === false ? PHP_INT_MAX : strlen($json);
    }

    /**
     * @param  list<ContentIssue>  $issues
     * @param  array<string, mixed>  $extra
     */
    private static function fail(array $issues, array $extra = []): Err
    {
        $issues = array_slice($issues, 0, self::MAX_REPORTED_ISSUES);

        return Result::fail(ErrorCode::ValidationFailed, $issues[0]->message ?? 'El contenido no es válido', [
            'fields' => ['content' => array_map(static fn (ContentIssue $i): string => "{$i->path}: {$i->message}", $issues)],
            'reason' => 'invalid_content',
            'issues' => array_map(static fn (ContentIssue $i): array => ['path' => $i->path, 'rule' => $i->rule, 'message' => $i->message], $issues),
        ] + $extra);
    }
}
