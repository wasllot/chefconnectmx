import { NextResponse, type NextRequest } from 'next/server';
import { isLocale } from '@/domain/shared/types';
import { getContainer } from '@/infrastructure/container';
import { getIdentity } from '@/web/session';

export const dynamic = 'force-dynamic';

/** Solo rutas internas con idioma (`/es/…`): evita usar este endpoint para redirigir a otro sitio. */
function safeNext(value: string | null): string {
  const path = value ?? '';
  const first = path.split('/')[1] ?? '';
  return /^\/(?!\/)[\w\-/?=&.%]*$/.test(path) && !path.includes('..') && isLocale(first)
    ? path
    : '/es/bookings';
}

/**
 * Destino de los enlaces de los correos de verificación de cuenta y de recuperación de contraseña: canjea el
 * código, abre la sesión y manda a la persona a donde corresponde (p. ej. elegir una nueva contraseña).
 */
export async function GET(request: NextRequest) {
  const { config } = await getContainer();
  const params = request.nextUrl.searchParams;
  const next = safeNext(params.get('next'));
  const locale = next.split('/')[1];

  const code = params.get('code');
  const identity = await getIdentity();
  const result = code ? await identity.completeEmailLink(code) : null;
  const target = result?.ok ? next : `/${locale}/login?error=link`;
  return NextResponse.redirect(new URL(target, config.env.APP_URL));
}
