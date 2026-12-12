import { NextResponse, type NextRequest } from 'next/server';
import { z } from 'zod';
import { getContainer } from '@/infrastructure/container';
import { forwardDownload } from '@/web/proxy-download';
import { getSessionUser } from '@/web/session';

export const dynamic = 'force-dynamic';

/**
 * Paquete de evidencia de un contracargo (HTML imprimible para responder la disputa en Mercado Pago). Solo el administrador: este
 * servidor reenvía `GET /admin/disputes/{id}/evidence` sin exponer la API. Cada descarga queda en el registro.
 */
export async function GET(_request: NextRequest, { params }: { params: Promise<{ id: string }> }) {
  const user = await getSessionUser();
  const { id } = await params;
  if (user?.role !== 'admin' || !z.uuid().safeParse(id).success)
    return new NextResponse(null, { status: 404 });

  const { moneyRisk, logger } = await getContainer();
  logger.info('Paquete de evidencia de contracargo descargado', {
    disputeId: id,
    adminId: user.id,
  });
  return forwardDownload(await moneyRisk.disputeEvidence(id));
}
