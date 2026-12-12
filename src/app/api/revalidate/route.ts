import { revalidatePath, revalidateTag } from 'next/cache';
import { NextResponse } from 'next/server';
import { loadConfig } from '@/config/env';
import { verifyRevalidation } from '@/web/cms/revalidate';

export const dynamic = 'force-dynamic';

/**
 * Aviso de la API al publicar (docs/API-CMS.md §6): firma HMAC-SHA256 del cuerpo crudo con `REVALIDATE_SECRET`, ventana de
 * 5 minutos y `revalidateTag` por etiqueta. La autorización es la firma: es un servicio, no una persona.
 *
 * Perfil `{ expire: 0 }` y no `'max'`: con `'max'` (guía de Next 16, «Revalidation Behavior») la primera visita después del
 * aviso todavía recibe lo guardado mientras se regenera; con `expire: 0` la siguiente petición ya pide la versión nueva,
 * que es lo que espera quien acaba de publicar. El costo es una espera en esa única petición.
 */
export async function POST(request: Request) {
  const rawBody = await request.text();
  const check = verifyRevalidation({
    rawBody,
    signature: request.headers.get('x-signature'),
    timestampHeader: request.headers.get('x-timestamp'),
    secret: loadConfig().env.REVALIDATE_SECRET,
    now: Math.floor(Date.now() / 1000),
  });
  if (!check.ok) {
    return NextResponse.json({ error: { code: check.reason } }, { status: check.status });
  }

  for (const tag of check.tags) revalidateTag(tag, { expire: 0 });
  for (const path of check.paths) revalidatePath(path);
  return NextResponse.json({ data: { tags: check.tags.length, paths: check.paths.length } });
}
