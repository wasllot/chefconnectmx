<?php

declare(strict_types=1);

namespace App\Application\UseCases\Seo;

use App\Application\Ports\AuditEntry;
use App\Application\Ports\AuditLog;
use App\Application\Ports\Cms\CmsTransaction;
use App\Application\UseCases\Cms\CacheTags;
use App\Application\UseCases\Cms\CmsAccess;
use App\Application\UseCases\Cms\Revalidator;
use App\Domain\Cms\CmsError;
use App\Domain\Seo\Redirects\RedirectMatchType;
use App\Domain\Seo\Redirects\RedirectOrigin;
use App\Domain\Shared\Result;
use App\Domain\Shared\Text;

/**
 * Importa redirecciones desde CSV (las URL antiguas de WordPress, §3.5.8). Columnas `source,target,code` (y opcionales `type`,
 * `preserve_query`, `note`), con o sin encabezado; separador `,` o `;` (Excel en español); con o sin BOM. Cada fila pasa por las
 * mismas reglas que una redirección hecha a mano: los orígenes ya existentes se omiten y los errores se reportan por línea.
 */
final class ImportRedirects
{
    public const MAX_ROWS = 5000;

    private const ALIASES = [
        'source' => ['source', 'origen', 'from', 'source_path'],
        'target' => ['target', 'destino', 'to'],
        'code' => ['code', 'status', 'status_code', 'codigo', 'código'],
        'type' => ['type', 'match_type', 'tipo'],
        'preserve_query' => ['preserve_query', 'conservar_query'],
        'note' => ['note', 'nota'],
    ];

    public function __construct(
        private readonly RedirectWriter $writer,
        private readonly CmsTransaction $transaction,
        private readonly Revalidator $revalidator,
        private readonly AuditLog $audit,
    ) {}

    /** @return Result<ImportReport> */
    public function execute(ImportRedirectsInput $input): Result
    {
        $allowed = CmsAccess::requireEditor($input->actor);
        if ($allowed->isErr()) {
            return $allowed;
        }
        $rows = self::rows($input->csv);
        if ($rows === []) {
            return CmsError::invalid('file', 'El CSV está vacío', 'empty_csv');
        }
        $columns = self::columns($rows[0]['cells']);
        if ($columns !== null) {
            array_shift($rows);
        }
        $columns ??= ['source' => 0, 'target' => 1, 'code' => 2, 'type' => null, 'preserve_query' => null, 'note' => null];
        if (count($rows) > self::MAX_ROWS) {
            return CmsError::invalid('file', 'Máximo '.self::MAX_ROWS.' redirecciones por archivo', 'too_many_rows');
        }

        $report = $this->transaction->run(function () use ($rows, $columns, $input): ImportReport {
            $engine = $this->writer->engine();
            $created = 0;
            $skipped = 0;
            $errors = [];
            foreach ($rows as ['line' => $line, 'cells' => $cells]) {
                $draft = self::draft($cells, $columns);
                if (is_string($draft)) {
                    $errors[] = ['line' => $line, 'message' => $draft];

                    continue;
                }
                $result = $this->writer->create($draft, RedirectOrigin::Import, $input->actor->userId, $engine);
                if ($result->isOk()) {
                    $created++;
                    $engine = $engine->withRule($result->value());
                } elseif (($result->error()->details['reason'] ?? null) === 'duplicate_source') {
                    $skipped++;
                } else {
                    $errors[] = ['line' => $line, 'message' => $result->error()->getMessage()];
                }
            }
            $this->audit->record(new AuditEntry($input->actor->userId, 'seo.redirects.imported', 'redirect', 'import', [
                'created' => $created,
                'skipped' => $skipped,
                'errors' => count($errors),
            ]));

            return new ImportReport($created, $skipped, $errors);
        });
        if ($report->created > 0) {
            $this->revalidator->tags([CacheTags::REDIRECTS]);
        }

        return Result::ok($report);
    }

    /** @return list<array{line: int, cells: list<string>}> */
    private static function rows(string $csv): array
    {
        $csv = (string) preg_replace('/^\xEF\xBB\xBF/', '', $csv);
        $firstLine = strtok($csv, "\r\n");
        $delimiter = is_string($firstLine) && substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';
        $handle = fopen('php://memory', 'r+');
        if ($handle === false) {
            return [];
        }
        fwrite($handle, $csv);
        rewind($handle);
        $rows = [];
        $line = 0;
        while (($cells = fgetcsv($handle, 0, $delimiter, '"', '')) !== false) {
            $line++;
            $cells = array_map(static fn (?string $cell): string => Text::trim((string) $cell), $cells);
            if (implode('', $cells) !== '') {
                $rows[] = ['line' => $line, 'cells' => $cells];
            }
        }
        fclose($handle);

        return $rows;
    }

    /**
     * Columnas por encabezado, o null si la primera fila no es un encabezado.
     *
     * @param  list<string>  $header
     * @return array{source: int, target: int, code: ?int, type: ?int, preserve_query: ?int, note: ?int}|null
     */
    private static function columns(array $header): ?array
    {
        $normalized = array_map(static fn (string $cell): string => mb_strtolower($cell), $header);
        $found = [];
        foreach (self::ALIASES as $column => $aliases) {
            $index = null;
            foreach ($normalized as $i => $name) {
                if (in_array($name, $aliases, true)) {
                    $index = $i;
                    break;
                }
            }
            $found[$column] = $index;
        }
        if ($found['source'] === null || $found['target'] === null) {
            return null;
        }

        return [
            'source' => $found['source'],
            'target' => $found['target'],
            'code' => $found['code'],
            'type' => $found['type'],
            'preserve_query' => $found['preserve_query'],
            'note' => $found['note'],
        ];
    }

    /**
     * La redirección de una fila, o el mensaje de error.
     *
     * @param  list<string>  $cells
     * @param  array{source: int, target: int, code: ?int, type: ?int, preserve_query: ?int, note: ?int}  $columns
     */
    private static function draft(array $cells, array $columns): RedirectDraft|string
    {
        $cell = static fn (?int $index): string => $index === null ? '' : ($cells[$index] ?? '');
        $code = $cell($columns['code']);
        if ($code !== '' && preg_match('/^\d{3}$/', $code) !== 1) {
            return "Código no válido: {$code}";
        }
        $type = mb_strtolower($cell($columns['type']));
        $matchType = $type === '' ? RedirectMatchType::Exact : RedirectMatchType::tryFrom($type);
        if ($matchType === null) {
            return "Tipo no válido: {$type} (exact, prefix o regex)";
        }
        $preserve = mb_strtolower($cell($columns['preserve_query']));

        return new RedirectDraft(
            source: $cell($columns['source']),
            target: $cell($columns['target']),
            statusCode: $code === '' ? 301 : (int) $code,
            matchType: $matchType,
            preserveQuery: ! in_array($preserve, ['0', 'false', 'no', 'n'], true),
            isActive: true,
            note: $cell($columns['note']) === '' ? null : $cell($columns['note']),
        );
    }
}
