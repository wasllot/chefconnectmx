import { NextResponse, type NextRequest } from 'next/server';
import { z } from 'zod';
import { getContainer } from '@/infrastructure/container';
import { forwardDownload } from '@/web/proxy-download';
import { getSessionUser } from '@/web/session';

export const dynamic = 'force-dynamic';

/**
 * Abre un documento privado de un aliado (INE, comprobante, CV…). Solo el administrador, y los documentos nunca
 * tienen una URL pública: este servidor hace de proxy autenticado de `GET /admin/documents/{id}` (el navegador nunca
 * habla con la API). Cada apertura queda en el registro.
 */
export async function GET(_request: NextRequest, { params }: { params: Promise<{ id: string }> }) {
  const user = await getSessionUser();
  const { id } = await params;
  // Para quien no es administrador el documento "no existe": no se revela nada.
  if (user?.role !== 'admin' || !z.uuid().safeParse(id).success)
    return new NextResponse(null, { status: 404 });

  const { downloads, logger } = await getContainer();
  logger.info('Documento de aliado abierto', { documentId: id, adminId: user.id });
  return forwardDownload(await downloads.adminDocument(id));
}
