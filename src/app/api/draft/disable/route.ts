import { cookies, draftMode } from 'next/headers';
import { redirect } from 'next/navigation';
import { PREVIEW_COOKIE } from '@/web/cms/page';

export const dynamic = 'force-dynamic';

/** Solo rutas públicas del sitio con idioma (`/es`, `/es/nosotros`): nunca otro host. */
const SAFE_PATH = /^\/(es|en)(\/[a-z0-9-]+(\/[a-z0-9-]+){0,3})?$/;

/**
 * Salida de la vista previa: apaga Draft Mode, borra el token y vuelve a la página (ya publicada). No exige sesión: solo
 * apaga algo de quien lo pide (así también sale quien cerró sesión mientras previsualizaba).
 */
export async function GET(request: Request) {
  const path = new URL(request.url).searchParams.get('path') ?? '';
  (await draftMode()).disable();
  (await cookies()).delete(PREVIEW_COOKIE);
  redirect(SAFE_PATH.test(path) ? path : '/');
}
