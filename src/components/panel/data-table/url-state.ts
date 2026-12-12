import {
  debounce,
  parseAsArrayOf,
  parseAsInteger,
  parseAsString,
  parseAsStringLiteral,
} from 'nuqs';

/**
 * Estado de las tablas del panel en la URL (nuqs): página, tamaño, orden, búsqueda, periodo y columnas ocultas. Los
 * cambios de datos (`shallow: false`) vuelven a pedir la página al servidor, que es quien consulta la API; las
 * columnas ocultas solo cambian la vista (`shallow: true`).
 */
export const PER_PAGE_OPTIONS = [10, 25, 50, 100] as const;

const server = { shallow: false, history: 'replace' } as const;

export const tableParsers = {
  page: parseAsInteger.withDefault(1).withOptions({ ...server, history: 'push' }),
  perPage: parseAsInteger.withDefault(25).withOptions(server),
  sort: parseAsString.withOptions(server),
  dir: parseAsStringLiteral(['asc', 'desc'] as const).withOptions(server),
  q: parseAsString.withDefault('').withOptions({ ...server, limitUrlUpdates: debounce(350) }),
  from: parseAsString.withOptions(server),
  to: parseAsString.withOptions(server),
  hide: parseAsArrayOf(parseAsString)
    .withDefault([])
    .withOptions({ shallow: true, history: 'replace' }),
};

export const filterParser = parseAsString.withOptions(server);
