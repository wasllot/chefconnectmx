import { getTranslations } from 'next-intl/server';
import { cookies, draftMode } from 'next/headers';
import { redirect } from 'next/navigation';
import { loadConfig } from '@/config/env';
import { DEFAULT_LOCALE } from '@/domain/shared/types';
import { getContainer } from '@/infrastructure/container';
import { PREVIEW_COOKIE } from '@/web/cms/page';
import { publicPath } from '@/web/cms/paths';
import { getSessionUser } from '@/web/session';

export const dynamic = 'force-dynamic';

/** Vida máxima de un token de vista previa (la API no emite tokens de más de 30 minutos). */
const PREVIEW_MAX_AGE = 30 * 60;

async function refuse(status: number, key: 'forbidden' | 'expired') {
  const t = await getTranslations({ locale: DEFAULT_LOCALE, namespace: 'cms.preview.errors' });
  return new Response(t(key), {
    status,
    headers: { 'Content-Type': 'text/plain; charset=utf-8', 'Cache-Control': 'no-store' },
  });
}

/**
 * Entrada a la vista previa (docs/API-CMS.md §7): el editor abre `/api/draft?token=…`. Exige una sesión del equipo de
 * contenido (`editor` o `admin`), valida el token contra `GET /cms/pages/preview`, activa Draft Mode, guarda el token en
 * una cookie httpOnly y redirige a la ruta de la página que dice la API (nunca a una que venga en la URL).
 */
export async function GET(request: Request) {
  const token = new URL(request.url).searchParams.get('token') ?? '';
  if (token === '' || token.length > 4096) return refuse(400, 'expired');

  const user = await getSessionUser();
  if (!user || (user.role !== 'editor' && user.role !== 'admin')) return refuse(403, 'forbidden');

  const { cms } = await getContainer();
  const page = await cms.previewPage(token);
  if (!page) return refuse(403, 'expired');

  (await draftMode()).enable();
  (await cookies()).set(PREVIEW_COOKIE, token, {
    httpOnly: true,
    sameSite: 'lax',
    secure: loadConfig().isProduction,
    path: '/',
    maxAge: PREVIEW_MAX_AGE,
  });
  redirect(publicPath(page.locale, page.path));
}
