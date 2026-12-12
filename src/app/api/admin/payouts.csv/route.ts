import { NextResponse, type NextRequest } from 'next/server';
import { getContainer } from '@/infrastructure/container';
import { forwardDownload } from '@/web/proxy-download';
import { getSessionUser } from '@/web/session';

export const dynamic = 'force-dynamic';

/**
 * Exporta las liquidaciones para contabilidad: `?kind=due` (pendientes, con CLABE) o `?kind=paid` (ya registradas).
 * Hace de proxy autenticado de `GET /admin/payouts/export?kind=` (el navegador nunca habla con la API).
 */
export async function GET(request: NextRequest) {
  const user = await getSessionUser();
  if (user?.role !== 'admin') return new NextResponse(null, { status: 404 });

  const { logger, downloads } = await getContainer();
  const kind = request.nextUrl.searchParams.get('kind') === 'due' ? 'due' : 'paid';
  logger.info('Exportación de liquidaciones', { kind, adminId: user.id });
  return forwardDownload(await downloads.payoutsExport(kind));
}
