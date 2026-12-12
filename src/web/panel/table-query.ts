import type { TableQuery } from '@/application/read-models/panels';

/**
 * Lectura en el servidor del estado de una tabla del panel que vive en la URL (lo escribe nuqs en el cliente). Todo
 * se valida contra listas cerradas: un valor desconocido se ignora y vale el de por omisión (la API valida otra vez).
 */
export type SearchParams = Readonly<Record<string, string | string[] | undefined>>;

export interface TableSpec {
  readonly sorts: readonly string[];
  readonly defaultSort: string;
  readonly defaultDir: 'asc' | 'desc';
  /** Filtro → valores permitidos (`'uuid'` = un UUID; `'any'` = texto libre corto). */
  readonly filters?: Readonly<Record<string, readonly string[] | 'uuid' | 'any'>>;
}

export interface ResolvedTableQuery extends TableQuery {
  readonly page: number;
  readonly perPage: number;
  readonly sort: string;
  readonly dir: 'asc' | 'desc';
  readonly q: string;
  readonly filters: Readonly<Record<string, string | undefined>>;
}

const PER_PAGE = [10, 25, 50, 100];
const UUID = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i;
const LOCAL_DATE = /^\d{4}-\d{2}-\d{2}$/;

export const first = (value: string | string[] | undefined): string | undefined =>
  Array.isArray(value) ? value[0] : value;

export const localDate = (value: string | string[] | undefined): string | undefined => {
  const v = first(value);
  return v && LOCAL_DATE.test(v) ? v : undefined;
};

export function readTableQuery(params: SearchParams, spec: TableSpec): ResolvedTableQuery {
  const page = Number(first(params['page']));
  const perPage = Number(first(params['perPage']));
  const sort = first(params['sort']);
  const dir = first(params['dir']);
  const filters: Record<string, string | undefined> = {};
  for (const [key, allowed] of Object.entries(spec.filters ?? {})) {
    const value = first(params[key])?.trim();
    if (!value) continue;
    if (allowed === 'uuid') filters[key] = UUID.test(value) ? value : undefined;
    else if (allowed === 'any') filters[key] = value.slice(0, 100);
    else filters[key] = allowed.includes(value) ? value : undefined;
  }
  const validSort = sort && spec.sorts.includes(sort) ? sort : spec.defaultSort;
  return {
    page: Number.isSafeInteger(page) && page >= 1 ? page : 1,
    perPage: PER_PAGE.includes(perPage) ? perPage : 25,
    sort: validSort,
    // Sin dirección: la de por omisión para el orden por omisión; ascendente al elegir otra columna.
    dir:
      dir === 'asc' || dir === 'desc'
        ? dir
        : validSort === spec.defaultSort
          ? spec.defaultDir
          : 'asc',
    q: (first(params['q']) ?? '').trim().slice(0, 100),
    from: localDate(params['from']),
    to: localDate(params['to']),
    filters,
  };
}
