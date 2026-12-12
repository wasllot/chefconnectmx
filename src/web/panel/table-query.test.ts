import { describe, expect, it } from 'vitest';
import { readTableQuery } from './table-query';

const SPEC = {
  sorts: ['createdAt', 'name'],
  defaultSort: 'createdAt',
  defaultDir: 'desc',
  filters: { status: ['open', 'resolved'], allyId: 'uuid', zone: 'any' },
} as const;

describe('readTableQuery', () => {
  it('sin parámetros usa los valores por omisión', () => {
    expect(readTableQuery({}, SPEC)).toEqual({
      page: 1,
      perPage: 25,
      sort: 'createdAt',
      dir: 'desc',
      q: '',
      from: undefined,
      to: undefined,
      filters: {},
    });
  });

  it('ignora valores fuera de las listas cerradas', () => {
    const query = readTableQuery(
      {
        page: '-3',
        perPage: '33',
        sort: 'password',
        dir: 'sideways',
        from: '10/01/2027',
        status: 'deleted',
        allyId: 'not-a-uuid',
      },
      SPEC,
    );
    expect(query.page).toBe(1);
    expect(query.perPage).toBe(25);
    expect(query.sort).toBe('createdAt');
    expect(query.dir).toBe('desc');
    expect(query.from).toBeUndefined();
    expect(query.filters).toEqual({ status: undefined, allyId: undefined });
  });

  it('acepta valores válidos y recorta la búsqueda', () => {
    const query = readTableQuery(
      {
        page: '3',
        perPage: '50',
        sort: 'name',
        dir: 'asc',
        q: `  ${'x'.repeat(150)}  `,
        from: '2027-01-01',
        to: ['2027-01-31', '2027-02-01'],
        status: 'open',
        allyId: '00000000-0000-4000-9000-000000000010',
        zone: 'sayulita',
      },
      SPEC,
    );
    expect(query).toMatchObject({
      page: 3,
      perPage: 50,
      sort: 'name',
      dir: 'asc',
      from: '2027-01-01',
      to: '2027-01-31',
    });
    expect(query.q).toHaveLength(100);
    expect(query.filters).toEqual({
      status: 'open',
      allyId: '00000000-0000-4000-9000-000000000010',
      zone: 'sayulita',
    });
  });
});
