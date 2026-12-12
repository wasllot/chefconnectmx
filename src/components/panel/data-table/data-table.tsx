'use client';

import {
  columnVisibilityFeature,
  createColumnHelper,
  tableFeatures,
  useTable,
  type ColumnVisibilityState,
} from '@tanstack/react-table';
import {
  ArrowDown,
  ArrowUp,
  ArrowUpDown,
  ChevronLeft,
  ChevronRight,
  ChevronsLeft,
  ChevronsRight,
  Columns3,
} from 'lucide-react';
import { useTranslations } from 'next-intl';
import { useQueryStates } from 'nuqs';
import { useMemo, useTransition, type ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { cn } from '@/components/ui/cn';
import {
  DropdownMenu,
  DropdownMenuCheckboxItem,
  DropdownMenuContent,
  DropdownMenuLabel,
  DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { NativeSelect } from '@/components/ui/field';
import { PER_PAGE_OPTIONS, tableParsers } from './url-state';

export interface DataTableColumn {
  readonly id: string;
  readonly header: string;
  /** Clave de orden de la API (si la columna se puede ordenar). */
  readonly sortKey?: string;
  /** Dirección al ordenar por primera vez (fechas y montos: `desc`). */
  readonly firstDir?: 'asc' | 'desc';
  /** `false` para columnas que no se pueden ocultar (folio, acciones). */
  readonly hideable?: boolean;
  readonly align?: 'start' | 'end' | 'center';
  readonly className?: string;
  /** Oculta el encabezado visualmente (acciones) pero lo deja para lectores de pantalla. */
  readonly srOnlyHeader?: boolean;
}

export interface DataTableRow {
  readonly id: string;
  readonly cells: Readonly<Record<string, ReactNode>>;
  /** Resalta la fila (vencida, con reclamación…). */
  readonly tone?: 'warning' | 'danger' | 'muted';
}

const features = tableFeatures({ columnVisibilityFeature });
const helper = createColumnHelper<typeof features, DataTableRow>();

/**
 * Tabla de datos del panel sobre TanStack Table 9: los datos ya vienen paginados, filtrados y ordenados del servidor
 * (la API); aquí se controlan el orden, la página y las columnas visibles desde la URL (nuqs). Las celdas llegan ya
 * renderizadas desde el servidor, así que pueden ser componentes de servidor (insignias traducidas, enlaces, botones
 * de formularios con Server Actions).
 */
export function DataTable({
  columns,
  rows,
  total,
  page,
  perPage,
  sort,
  dir,
  caption,
  toolbar,
  empty,
  paginated = true,
}: {
  columns: readonly DataTableColumn[];
  rows: readonly DataTableRow[];
  total: number;
  page: number;
  perPage: number;
  sort?: string | null;
  dir?: 'asc' | 'desc' | null;
  caption: string;
  toolbar?: ReactNode;
  empty?: ReactNode;
  paginated?: boolean;
}) {
  const t = useTranslations('panel.table');
  const [pending, startTransition] = useTransition();
  const [, setState] = useQueryStates(tableParsers, { startTransition });
  const [{ hide }] = useQueryStates({ hide: tableParsers.hide });

  const columnDefs = useMemo(
    () =>
      columns.map((column) =>
        helper.display({
          id: column.id,
          header: column.header,
          enableHiding: column.hideable !== false,
          cell: ({ row }) => row.original.cells[column.id] ?? null,
        }),
      ),
    [columns],
  );
  const data = useMemo(() => [...rows], [rows]);
  const columnVisibility = useMemo<ColumnVisibilityState>(
    () => Object.fromEntries(hide.map((id) => [id, false])),
    [hide],
  );

  const table = useTable({
    features,
    columns: columnDefs,
    data,
    getRowId: (row) => row.id,
    state: { columnVisibility },
    onColumnVisibilityChange: (updater) => {
      const next = typeof updater === 'function' ? updater(columnVisibility) : updater;
      void setState({ hide: Object.keys(next).filter((id) => next[id] === false) });
    },
  });

  const byId = new Map(columns.map((column) => [column.id, column]));
  const pages = Math.max(1, Math.ceil(total / perPage));
  const from = total === 0 ? 0 : (page - 1) * perPage + 1;
  const to = Math.min(total, page * perPage);

  const toggleSort = (column: DataTableColumn) => {
    if (!column.sortKey) return;
    const nextDir =
      sort === column.sortKey ? (dir === 'asc' ? 'desc' : 'asc') : (column.firstDir ?? 'asc');
    void setState({ sort: column.sortKey, dir: nextDir, page: 1 });
  };

  const hideable = table.getAllLeafColumns().filter((column) => column.getCanHide());

  return (
    <div className="panel-table overflow-hidden rounded-2xl border border-line bg-white">
      <div className="flex flex-wrap items-center gap-2 border-b border-line px-3 py-3 sm:px-4">
        <div className="flex min-w-0 flex-1 flex-wrap items-center gap-2">{toolbar}</div>
        {hideable.length > 1 && (
          <DropdownMenu>
            <DropdownMenuTrigger asChild>
              <Button size="sm" variant="secondary">
                <Columns3 aria-hidden="true" />
                {t('columns')}
              </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end">
              <DropdownMenuLabel>{t('visibleColumns')}</DropdownMenuLabel>
              {hideable.map((column) => (
                <DropdownMenuCheckboxItem
                  key={column.id}
                  checked={column.getIsVisible()}
                  onCheckedChange={(value) => column.toggleVisibility(value === true)}
                  onSelect={(event) => event.preventDefault()}
                >
                  {byId.get(column.id)?.header ?? column.id}
                </DropdownMenuCheckboxItem>
              ))}
            </DropdownMenuContent>
          </DropdownMenu>
        )}
      </div>

      <div
        className={cn('relative overflow-x-auto transition-opacity', pending && 'opacity-60')}
        aria-busy={pending}
      >
        <table className="w-full min-w-[640px] border-collapse text-left text-sm">
          <caption className="sr-only">
            {caption}
            {total > 0 && ` — ${t('range', { from, to, total })}`}
          </caption>
          <thead className="bg-cream/70">
            {table.getHeaderGroups().map((group) => (
              <tr key={group.id}>
                {group.headers.map((header) => {
                  const column = byId.get(header.column.id);
                  if (!column) return null;
                  const sorted = column.sortKey && sort === column.sortKey ? dir : null;
                  return (
                    <th
                      key={header.id}
                      scope="col"
                      aria-sort={
                        sorted === 'asc'
                          ? 'ascending'
                          : sorted === 'desc'
                            ? 'descending'
                            : undefined
                      }
                      className={cn(
                        'border-b border-line px-4 py-2.5 text-xs font-semibold tracking-wide whitespace-nowrap text-stone uppercase',
                        column.align === 'end' && 'text-right',
                        column.align === 'center' && 'text-center',
                        column.className,
                      )}
                    >
                      {column.srOnlyHeader ? (
                        <span className="sr-only">{column.header}</span>
                      ) : column.sortKey ? (
                        <button
                          type="button"
                          onClick={() => toggleSort(column)}
                          className={cn(
                            'inline-flex items-center gap-1 rounded-md uppercase hover:text-ink focus-visible:ring-2 focus-visible:ring-brand-700 focus-visible:outline-none',
                            column.align === 'end' && 'flex-row-reverse',
                            sorted && 'text-ink',
                          )}
                        >
                          {column.header}
                          {sorted === 'asc' ? (
                            <ArrowUp className="size-3.5" aria-hidden="true" />
                          ) : sorted === 'desc' ? (
                            <ArrowDown className="size-3.5" aria-hidden="true" />
                          ) : (
                            <ArrowUpDown className="size-3.5 opacity-40" aria-hidden="true" />
                          )}
                          <span className="sr-only">{t('sortBy', { column: column.header })}</span>
                        </button>
                      ) : (
                        column.header
                      )}
                    </th>
                  );
                })}
              </tr>
            ))}
          </thead>
          <tbody>
            {table.getRowModel().rows.map((row) => (
              <tr
                key={row.id}
                className={cn(
                  'group border-b border-line/70 transition-colors last:border-b-0 hover:bg-brand-50/40',
                  row.original.tone === 'warning' && 'bg-warning/[0.04]',
                  row.original.tone === 'danger' && 'bg-danger/[0.04]',
                  row.original.tone === 'muted' && 'text-stone',
                )}
              >
                {row.getVisibleCells().map((cell) => {
                  const column = byId.get(cell.column.id);
                  return (
                    <td
                      key={cell.id}
                      className={cn(
                        'px-4 py-3 align-middle',
                        column?.align === 'end' && 'text-right tabular-nums',
                        column?.align === 'center' && 'text-center',
                        column?.className,
                      )}
                    >
                      <table.FlexRender cell={cell} />
                    </td>
                  );
                })}
              </tr>
            ))}
          </tbody>
        </table>
        {rows.length === 0 && <div className="p-4">{empty ?? <DefaultEmpty />}</div>}
      </div>

      {paginated && total > 0 && (
        <div className="flex flex-wrap items-center justify-between gap-3 border-t border-line px-3 py-3 text-sm sm:px-4">
          <p className="text-stone" aria-live="polite">
            {t('range', { from, to, total })}
          </p>
          <div className="flex flex-wrap items-center gap-3">
            <label className="flex items-center gap-2 text-stone">
              <span>{t('perPage')}</span>
              <NativeSelect
                value={perPage}
                onChange={(event) =>
                  void setState({ perPage: Number(event.target.value), page: 1 })
                }
                className="h-8 w-[4.5rem] py-1 text-xs"
              >
                {PER_PAGE_OPTIONS.map((option) => (
                  <option key={option} value={option}>
                    {option}
                  </option>
                ))}
              </NativeSelect>
            </label>
            <nav aria-label={t('pagination')} className="flex items-center gap-1">
              <PageButton
                label={t('first')}
                disabled={page <= 1}
                onClick={() => void setState({ page: 1 })}
              >
                <ChevronsLeft />
              </PageButton>
              <PageButton
                label={t('previous')}
                disabled={page <= 1}
                onClick={() => void setState({ page: page - 1 })}
              >
                <ChevronLeft />
              </PageButton>
              <span className="px-2 text-xs font-semibold text-ink tabular-nums">
                {t('pageOf', { page, pages })}
              </span>
              <PageButton
                label={t('next')}
                disabled={page >= pages}
                onClick={() => void setState({ page: page + 1 })}
              >
                <ChevronRight />
              </PageButton>
              <PageButton
                label={t('last')}
                disabled={page >= pages}
                onClick={() => void setState({ page: pages })}
              >
                <ChevronsRight />
              </PageButton>
            </nav>
          </div>
        </div>
      )}
    </div>
  );
}

function PageButton({
  label,
  disabled,
  onClick,
  children,
}: {
  label: string;
  disabled: boolean;
  onClick: () => void;
  children: ReactNode;
}) {
  return (
    <Button
      type="button"
      size="icon-sm"
      variant="ghost"
      aria-label={label}
      disabled={disabled}
      onClick={onClick}
      className="[&_svg]:size-4"
    >
      {children}
    </Button>
  );
}

function DefaultEmpty() {
  const t = useTranslations('panel.table');
  return <p className="py-10 text-center text-sm text-stone">{t('empty')}</p>;
}
