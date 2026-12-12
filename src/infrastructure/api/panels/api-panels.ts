import type { UserRole } from '@/application/actor';
import type {
  AdminOverview,
  AdminTable,
  AdminTables,
  AllyCalendar,
  AllyEarnings,
  AllyPanelSummary,
  AllyReviews,
  AllyScope,
  AllyStats,
  AllyToday,
  BookingTimeline,
  DateRangeQuery,
  Granularity,
  Page,
  Panels,
  RoleChange,
  TableQuery,
  Timeseries,
  TimeseriesMetric,
  WorkQueue,
} from '@/application/read-models/panels';
import type { Result } from '@/domain/shared/result';
import type { ApiClient, QueryValue } from '../api-client';
import type { Json } from '../revive';
import {
  reviveAllyCalendar,
  reviveAllyEarnings,
  reviveAllyReviews,
  reviveAllySummary,
  reviveAllyStats,
  reviveAllyToday,
  reviveOverview,
  revivePage,
  reviveQueue,
  reviveTimeline,
} from './revive-panels';

const enc = encodeURIComponent;

/** Las descargas pueden tardar más que una lectura (hasta 10 000 filas). */
const EXPORT_TIMEOUT_MS = 60_000;

/** Consulta de una tabla: paginación, búsqueda, orden, periodo y filtros propios (vacíos se omiten). */
function tableQuery(query: TableQuery, paged = true): Record<string, QueryValue> {
  const out: Record<string, QueryValue> = {
    q: query.q?.trim() || undefined,
    sort: query.sort || undefined,
    dir: query.dir,
    from: query.from || undefined,
    to: query.to || undefined,
  };
  if (paged) {
    out['page'] = query.page;
    out['perPage'] = query.perPage;
  }
  for (const [key, value] of Object.entries(query.filters ?? {})) {
    if (value !== undefined && value !== '') out[key] = value;
  }
  return out;
}

const rangeQuery = (range: DateRangeQuery): Record<string, QueryValue> => ({
  from: range.from || undefined,
  to: range.to || undefined,
});

const scopeQuery = (scope?: AllyScope): Record<string, QueryValue> =>
  scope?.allyId ? { allyId: scope.allyId } : {};

/**
 * Paneles de administración y del aliado vía la API de Laravel (`/panel/*`, docs/API-PANELS.md). La API decide quién
 * puede ver qué; aquí solo se arma la consulta y se reconstruyen fechas y montos.
 */
export class ApiPanels implements Panels {
  constructor(private readonly client: ApiClient) {}

  async overview(range: DateRangeQuery): Promise<AdminOverview> {
    const data = await this.client.read<Json<AdminOverview>>('/panel/admin/overview', {
      query: rangeQuery(range),
    });
    return reviveOverview(data);
  }

  timeseries(
    metric: TimeseriesMetric,
    range: DateRangeQuery & { readonly granularity?: Granularity },
  ): Promise<Timeseries> {
    return this.client.read<Timeseries>('/panel/admin/timeseries', {
      query: { metric, granularity: range.granularity, ...rangeQuery(range) },
    });
  }

  async queue(): Promise<WorkQueue> {
    return reviveQueue(await this.client.read<Json<WorkQueue>>('/panel/admin/queue'));
  }

  async table<T extends AdminTable>(table: T, query: TableQuery): Promise<Page<AdminTables[T]>> {
    const data = await this.client.read<unknown>(`/panel/admin/${table}`, {
      query: tableQuery(query),
    });
    return revivePage(table, data);
  }

  async timeline(folio: string): Promise<BookingTimeline | null> {
    const data = await this.client.readOrNull<unknown>(
      `/panel/admin/bookings/${enc(folio)}/timeline`,
    );
    return data === null ? null : reviveTimeline(data);
  }

  changeUserRole(userId: string, role: UserRole): Promise<Result<RoleChange>> {
    return this.client.request<RoleChange>('PUT', `/panel/admin/users/${enc(userId)}/role`, {
      json: { role },
    });
  }

  async allySummary(scope?: AllyScope): Promise<AllyPanelSummary | null> {
    const data = await this.client.readOrNull<Json<AllyPanelSummary>>('/panel/ally/summary', {
      query: scopeQuery(scope),
    });
    return data === null ? null : reviveAllySummary(data);
  }

  async allyToday(scope?: AllyScope): Promise<AllyToday | null> {
    const data = await this.client.readOrNull<Json<AllyToday>>('/panel/ally/today', {
      query: scopeQuery(scope),
    });
    return data === null ? null : reviveAllyToday(data);
  }

  async allyCalendar(
    range: Required<DateRangeQuery>,
    scope?: AllyScope,
  ): Promise<AllyCalendar | null> {
    const data = await this.client.readOrNull<Json<AllyCalendar>>('/panel/ally/calendar', {
      query: { ...rangeQuery(range), ...scopeQuery(scope) },
    });
    return data === null ? null : reviveAllyCalendar(data);
  }

  async allyEarnings(range: DateRangeQuery, scope?: AllyScope): Promise<AllyEarnings | null> {
    const data = await this.client.readOrNull<Json<AllyEarnings>>('/panel/ally/earnings', {
      query: { ...rangeQuery(range), ...scopeQuery(scope) },
    });
    return data === null ? null : reviveAllyEarnings(data);
  }

  async allyStats(range: DateRangeQuery, scope?: AllyScope): Promise<AllyStats | null> {
    const data = await this.client.readOrNull<Json<AllyStats>>('/panel/ally/stats', {
      query: { ...rangeQuery(range), ...scopeQuery(scope) },
    });
    return data === null ? null : reviveAllyStats(data);
  }

  async allyReviews(
    query: { readonly page?: number; readonly perPage?: number; readonly rating?: number },
    scope?: AllyScope,
  ): Promise<AllyReviews | null> {
    const data = await this.client.readOrNull<Json<AllyReviews>>('/panel/ally/reviews', {
      query: {
        page: query.page,
        perPage: query.perPage,
        rating: query.rating,
        ...scopeQuery(scope),
      },
    });
    return data === null ? null : reviveAllyReviews(data);
  }

  exportAdminTable(table: AdminTable, query: TableQuery): Promise<Response> {
    return this.client.raw('GET', `/panel/admin/${table}/export`, {
      query: tableQuery(query, false),
      timeoutMs: EXPORT_TIMEOUT_MS,
    });
  }

  exportAllyEarnings(range: DateRangeQuery, scope?: AllyScope): Promise<Response> {
    return this.client.raw('GET', '/panel/ally/earnings/export', {
      query: { ...rangeQuery(range), ...scopeQuery(scope) },
      timeoutMs: EXPORT_TIMEOUT_MS,
    });
  }
}
