import { NextResponse, type NextRequest } from 'next/server';
import { ADMIN_TABLES, type AdminTable } from '@/application/read-models/panels';
import { getContainer } from '@/infrastructure/container';
import { forwardDownload } from '@/web/proxy-download';
import { getSessionUser } from '@/web/session';

export const dynamic = 'force-dynamic';

/** Filtros que se reenvían a la API tal cual (la API valida cada valor y responde 422 si no le sirve). */
const FILTER_KEYS = [
  'status',
  'allyType',
  'zone',
  'allyId',
  'dinerId',
  'dateField',
  'type',
  'published',
  'role',
  'visible',
  'rating',
  'action',
  'entity',
  'actorId',
] as const;

const LOCAL_DATE = /^\d{4}-\d{2}-\d{2}$/;
const UUID = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i;

/**
 * Descarga CSV de una tabla de los paneles (proxy autenticado de `GET /panel/admin/{tabla}/export` o
 * `GET /panel/ally/earnings/export`). Verifica la sesión y el rol aquí; la API vuelve a verificarlos. Para quien
 * descarga, el archivo solo existe o no existe (404).
 */
export async function GET(request: NextRequest, context: { params: Promise<{ table: string }> }) {
  const { table } = await context.params;
  const user = await getSessionUser();
  const { panels, logger } = await getContainer();
  if (!user) return new NextResponse(null, { status: 404 });

  const params = request.nextUrl.searchParams;
  const date = (key: string) => {
    const value = params.get(key);
    return value && LOCAL_DATE.test(value) ? value : undefined;
  };

  if (table === 'earnings') {
    const allyId = params.get('allyId');
    if (user.role !== 'ally' && !(user.role === 'admin' && allyId && UUID.test(allyId)))
      return new NextResponse(null, { status: 404 });
    logger.info('Exportación de ganancias', { userId: user.id });
    return forwardDownload(
      await panels.exportAllyEarnings(
        { from: date('from'), to: date('to') },
        user.role === 'admin' && allyId ? { allyId } : undefined,
      ),
    );
  }

  const adminTable = ADMIN_TABLES.find((t): t is AdminTable => t === table);
  if (!adminTable || user.role !== 'admin') return new NextResponse(null, { status: 404 });

  const filters: Record<string, string | undefined> = {};
  for (const key of FILTER_KEYS) {
    const value = params.get(key)?.trim();
    if (value) filters[key] = value.slice(0, 100);
  }
  const dir = params.get('dir');
  logger.info('Exportación de tabla del panel', { table: adminTable, adminId: user.id });
  return forwardDownload(
    await panels.exportAdminTable(adminTable, {
      q: params.get('q')?.slice(0, 100) || undefined,
      sort: params.get('sort') || undefined,
      dir: dir === 'asc' || dir === 'desc' ? dir : undefined,
      from: date('from'),
      to: date('to'),
      filters,
    }),
  );
}
