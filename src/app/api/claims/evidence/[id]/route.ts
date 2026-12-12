import { NextResponse, type NextRequest } from 'next/server';
import { z } from 'zod';
import { getContainer } from '@/infrastructure/container';
import { forwardDownload } from '@/web/proxy-download';
import { getSessionUser } from '@/web/session';

export const dynamic = 'force-dynamic';

/**
 * Abre un archivo de evidencia de una reclamación (foto o PDF). La evidencia nunca tiene URL pública: este servidor hace de proxy
 * autenticado de `GET /claims/evidence/{id}` y la API decide quién puede verla (el comensal de la reclamación, el aliado de la
 * reserva y el administrador); para cualquier otra persona el archivo "no existe".
 */
export async function GET(_request: NextRequest, { params }: { params: Promise<{ id: string }> }) {
  const user = await getSessionUser();
  const { id } = await params;
  if (!user || !z.uuid().safeParse(id).success) return new NextResponse(null, { status: 404 });

  const { moneyRisk } = await getContainer();
  return forwardDownload(await moneyRisk.claimEvidence(id));
}
