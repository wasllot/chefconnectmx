<?php

declare(strict_types=1);

/**
 * Catálogo del builder (CMS). La lista de bloques permitidos, los campos de texto enriquecido, los proveedores de "Incrustar",
 * los segmentos reservados y los límites del contenido viven en `shared/cms-blocks.json` (raíz del repositorio), el mismo
 * archivo que usa el front: así ambos lados validan contra la misma lista (prueba de contrato).
 *
 * En el servidor el archivo debe desplegarse junto a `backend/` (`../shared/cms-blocks.json`) o indicarse con `CMS_BLOCKS_FILE`.
 * Si falta, el catálogo queda vacío y la API rechaza todo contenido con `type_not_allowed` (falla cerrada, nunca abierta).
 *
 * @return array<string, mixed>
 */
$file = (string) (env('CMS_BLOCKS_FILE') ?: base_path('../shared/cms-blocks.json'));
$shared = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
$shared = is_array($shared) ? $shared : [];

/** @var list<array{type?: string, richText?: list<string>}> $blocks */
$blocks = is_array($shared['blocks'] ?? null) ? $shared['blocks'] : [];
$limits = is_array($shared['limits'] ?? null) ? $shared['limits'] : [];

return [
    'blocks_file' => $file,

    /** Tipos de bloque permitidos (`type` de cada componente de Puck). */
    'blocks' => array_values(array_filter(array_map(
        static fn (array $block): string => (string) ($block['type'] ?? ''),
        $blocks,
    ))),

    /** Campos que guardan HTML (se sanean con HTMLPurifier al guardar): tipo → rutas (`body`, `items[].answer`). */
    'rich_text' => array_filter(array_combine(
        array_map(static fn (array $block): string => (string) ($block['type'] ?? ''), $blocks),
        array_map(static fn (array $block): array => array_values(array_map('strval', (array) ($block['richText'] ?? []))), $blocks),
    ) ?: []),

    /** Hosts permitidos en el bloque "Incrustar" (YouTube con privacidad mejorada y Google Maps). */
    'embed_hosts' => array_values(array_map('strval', (array) ($shared['embedHosts'] ?? []))),

    /** Primer segmento de ruta que una página del builder no puede usar (rutas en código del front). */
    'reserved_segments' => array_values(array_map('strval', (array) ($shared['reservedSegments'] ?? []))),

    /** Rutas exactas de páginas en código que una página del CMS puede reemplazar aunque su primer segmento esté reservado. */
    'editable_paths' => array_values(array_map('strval', (array) ($shared['editablePaths'] ?? []))),

    'content_schema' => (int) ($shared['contentSchema'] ?? 1),
    'puck_version' => (string) ($shared['puckVersion'] ?? '0.24.2'),

    'limits' => [
        'max_bytes' => (int) ($limits['maxBytes'] ?? 524288),
        'max_depth' => (int) ($limits['maxDepth'] ?? 8),
        'max_nodes' => (int) ($limits['maxNodes'] ?? 600),
        'max_string_length' => (int) ($limits['maxStringLength'] ?? 5000),
        'max_rich_text_length' => (int) ($limits['maxRichTextLength'] ?? 60000),
    ],

    /**
     * Ocasiones con landing propia en el front (`src/lib/occasions.ts`): clave → nombre corto por idioma. Alimenta la variable
     * `%%occasion%%` de las plantillas SEO y las sugerencias de enlaces internos.
     */
    'occasions' => [
        'christmas' => ['es' => 'Cena de Navidad', 'en' => 'Christmas dinner'],
        'new-year' => ['es' => 'Cena de Año Nuevo', 'en' => "New Year's Eve dinner"],
        'birthday' => ['es' => 'Cumpleaños', 'en' => 'Birthday'],
        'romantic-dinner' => ['es' => 'Cena romántica', 'en' => 'Romantic dinner'],
        'bachelorette' => ['es' => 'Despedida de soltera o soltero', 'en' => 'Bachelor or bachelorette party'],
        'small-wedding' => ['es' => 'Bodas pequeñas', 'en' => 'Small weddings'],
    ],
];
