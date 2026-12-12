import {
  GONE_STATUS_CODES,
  REDIRECT_MATCH_TYPES,
  REDIRECT_STATUS_CODES,
  type RedirectMatchType,
} from './redirects';

/**
 * Lectura del CSV de redirecciones **antes de subirlo**, para mostrar una vista previa con los errores por línea. La
 * importación real la hace la API (`POST /admin/redirects/import`) con las mismas reglas: columnas `source,target,code`
 * (y opcionales `type`, `preserve_query`, `note`), con o sin encabezado, separador `,` o `;` (Excel en español) y con o
 * sin BOM.
 */

export const MAX_IMPORT_ROWS = 5000;

const ALIASES = {
  source: ['source', 'origen', 'from', 'source_path'],
  target: ['target', 'destino', 'to'],
  code: ['code', 'status', 'status_code', 'codigo', 'código'],
  type: ['type', 'match_type', 'tipo'],
  preserve_query: ['preserve_query', 'conservar_query'],
  note: ['note', 'nota'],
} as const;
type Column = keyof typeof ALIASES;
type Columns = Record<Column, number | null>;

export interface CsvRedirectRow {
  /** Número de registro en el archivo (1 = la primera fila, encabezado incluido). */
  readonly line: number;
  readonly source: string;
  readonly target: string;
  readonly statusCode: number;
  readonly matchType: RedirectMatchType;
  readonly preserveQuery: boolean;
  readonly note: string | null;
}

export type CsvRowProblem = 'invalidCode' | 'invalidType' | 'missingSource' | 'missingTarget';

export interface CsvRowError {
  readonly line: number;
  readonly problem: CsvRowProblem;
  /** El valor que causó el error (código o tipo). */
  readonly value: string;
}

export type CsvReadResult =
  | { readonly ok: false; readonly problem: 'empty' | 'tooManyRows' }
  | {
      readonly ok: true;
      readonly delimiter: ',' | ';';
      readonly hasHeader: boolean;
      readonly rows: readonly CsvRedirectRow[];
      readonly errors: readonly CsvRowError[];
    };

/** Registros de un CSV (comillas dobles, `""` como comilla escapada y saltos de línea dentro de comillas). */
export function parseCsv(text: string, delimiter: ',' | ';'): string[][] {
  const records: string[][] = [];
  let record: string[] = [];
  let cell = '';
  let quoted = false;
  for (let i = 0; i < text.length; i++) {
    const char = text[i]!;
    if (quoted) {
      if (char === '"') {
        if (text[i + 1] === '"') {
          cell += '"';
          i++;
        } else quoted = false;
      } else cell += char;
      continue;
    }
    if (char === '"' && cell.trim() === '') {
      quoted = true;
      cell = '';
    } else if (char === delimiter) {
      record.push(cell);
      cell = '';
    } else if (char === '\n' || char === '\r') {
      if (char === '\r' && text[i + 1] === '\n') i++;
      record.push(cell);
      records.push(record);
      record = [];
      cell = '';
    } else cell += char;
  }
  if (cell !== '' || record.length > 0) {
    record.push(cell);
    records.push(record);
  }
  return records;
}

function columnsFrom(header: readonly string[]): Columns | null {
  const names = header.map((cell) => cell.toLowerCase());
  const found = Object.fromEntries(
    (Object.keys(ALIASES) as Column[]).map((column) => {
      const index = names.findIndex((name) =>
        (ALIASES[column] as readonly string[]).includes(name),
      );
      return [column, index < 0 ? null : index];
    }),
  ) as Columns;
  return found.source === null || found.target === null ? null : found;
}

export function readRedirectCsv(raw: string): CsvReadResult {
  const text = raw.replace(/^﻿/, '');
  const firstLine = text.split(/\r?\n/, 1)[0] ?? '';
  const delimiter =
    (firstLine.match(/;/g) ?? []).length > (firstLine.match(/,/g) ?? []).length ? ';' : ',';
  const records = parseCsv(text, delimiter)
    .map((cells, index) => ({ line: index + 1, cells: cells.map((cell) => cell.trim()) }))
    .filter(({ cells }) => cells.join('') !== '');
  if (records.length === 0) return { ok: false, problem: 'empty' };

  const header = columnsFrom(records[0]!.cells);
  const dataRows = header ? records.slice(1) : records;
  if (dataRows.length > MAX_IMPORT_ROWS) return { ok: false, problem: 'tooManyRows' };
  const columns: Columns = header ?? {
    source: 0,
    target: 1,
    code: 2,
    type: null,
    preserve_query: null,
    note: null,
  };

  const rows: CsvRedirectRow[] = [];
  const errors: CsvRowError[] = [];
  for (const { line, cells } of dataRows) {
    const cell = (column: Column): string => {
      const index = columns[column];
      return index === null ? '' : (cells[index] ?? '');
    };
    const code = cell('code');
    if (code !== '' && !/^\d{3}$/.test(code)) {
      errors.push({ line, problem: 'invalidCode', value: code });
      continue;
    }
    const statusCode = code === '' ? 301 : Number(code);
    if (!(REDIRECT_STATUS_CODES as readonly number[]).includes(statusCode)) {
      errors.push({ line, problem: 'invalidCode', value: code });
      continue;
    }
    const type = cell('type').toLowerCase();
    const matchType = type === '' ? 'exact' : REDIRECT_MATCH_TYPES.find((t) => t === type);
    if (!matchType) {
      errors.push({ line, problem: 'invalidType', value: type });
      continue;
    }
    const source = cell('source');
    if (!source) {
      errors.push({ line, problem: 'missingSource', value: '' });
      continue;
    }
    const target = cell('target');
    if (!target && !GONE_STATUS_CODES.includes(statusCode)) {
      errors.push({ line, problem: 'missingTarget', value: '' });
      continue;
    }
    const note = cell('note');
    rows.push({
      line,
      source,
      target,
      statusCode,
      matchType,
      preserveQuery: !['0', 'false', 'no', 'n'].includes(cell('preserve_query').toLowerCase()),
      note: note === '' ? null : note,
    });
  }
  return { ok: true, delimiter, hasHeader: header !== null, rows, errors };
}
