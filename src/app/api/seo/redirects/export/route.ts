import { NextResponse } from 'next/server';
import { getContainer } from '@/infrastructure/container';
import { forwardDownload } from '@/web/proxy-download';
import { seoActionUser } from '@/web/seo/access';

export const dynamic = 'force-dynamic';

/**
 * Descarga el CSV de redirecciones (`GET /admin/redirects/export`, con BOM y reimportable). Verifica aquí la sesión y el
 * rol (editor o admin); la API vuelve a autorizar con el token de la sesión.
 */
export async function GET(): Promise<Response> {
  const user = await seoActionUser();
  if (!user) return new NextResponse(null, { status: 404 });
  const { seo } = await getContainer();
  try {
    return forwardDownload(await seo.exportRedirects());
  } catch {
    return new NextResponse(null, { status: 502 });
  }
}
