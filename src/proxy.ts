import createIntlMiddleware from 'next-intl/middleware';
import { NextResponse, type NextRequest } from 'next/server';
import enSeo from '../messages/en/seo.json';
import esSeo from '../messages/es/seo.json';
import { GONE_STATUS_CODES, withQuery } from './domain/seo/redirects';
import { routing } from './i18n/routing';
import { RedirectSnapshotSource } from './infrastructure/api/seo/redirect-snapshot';
import { SURFACE_HEADER, surfaceOf } from './web/surface';

const handleI18nRouting = createIntlMiddleware(routing);

declare global {
  var __chefconnectRedirects: RedirectSnapshotSource | undefined;
}

/** Secciones a las que nunca se aplican redirecciones del panel SEO (paneles y API). */
const EXCLUDED_SECTIONS = new Set(['admin', 'ally', 'api']);

/** Fuente de redirecciones de la API; se conserva entre peticiones y recargas en caliente (sin `API_URL`, ninguna). */
function redirectSource(): RedirectSnapshotSource | null {
  const apiUrl = process.env['API_URL'];
  if (!apiUrl) return null;
  globalThis.__chefconnectRedirects ??= new RedirectSnapshotSource({ apiUrl });
  return globalThis.__chefconnectRedirects;
}

const safeDecode = (path: string): string => {
  try {
    return decodeURIComponent(path);
  } catch {
    return path;
  }
};

const segmentsOf = (pathname: string) => pathname.split('/').filter(Boolean);

function localeOf(pathname: string): 'es' | 'en' {
  const first = segmentsOf(pathname)[0];
  return first === 'en' ? 'en' : 'es';
}

function isExcluded(pathname: string): boolean {
  const [first, second] = segmentsOf(pathname.toLowerCase());
  const section = first === 'es' || first === 'en' ? second : first;
  return section !== undefined && EXCLUDED_SECTIONS.has(section);
}

const escapeHtml = (text: string) =>
  text.replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c]!);

/** Página mínima para 410 (ya no existe) y 451 (no disponible por motivos legales), con su código HTTP. */
function goneResponse(status: number, locale: 'es' | 'en'): Response {
  const t = (locale === 'en' ? enSeo : esSeo).seo.gone;
  const title = status === 451 ? t.title451 : t.title410;
  const text = status === 451 ? t.text451 : t.text410;
  const html = `<!doctype html><html lang="${locale}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>${escapeHtml(title)}</title><style>body{margin:0;min-height:100vh;display:grid;place-items:center;background:#0b0b0b;color:#f6f1e7;font-family:Montserrat,Arial,sans-serif}main{max-width:36rem;padding:2rem}p.c{color:#b28d42;letter-spacing:.2em;font-size:.75rem}h1{font-weight:300;font-size:2.25rem;margin:.5rem 0 1rem}a{color:#000;background:#b28d42;padding:.75rem 1.25rem;border-radius:999px;text-decoration:none;display:inline-block;margin-top:1.5rem}</style></head><body><main><p class="c">${status}</p><h1>${escapeHtml(title)}</h1><p>${escapeHtml(text)}</p><a href="/${locale}">${escapeHtml(t.home)}</a></main></body></html>`;
  return new Response(html, {
    status,
    headers: {
      'Content-Type': 'text/html; charset=utf-8',
      'Cache-Control': 'public, max-age=60',
      'X-Robots-Tag': 'noindex',
    },
  });
}

/**
 * Redirecciones del panel SEO (docs/API-CMS.md §2): solo `GET`/`HEAD` de páginas públicas, con la ruta normalizada como
 * la API; exactas, luego prefijos y luego expresiones. Nunca rompe la petición: ante cualquier fallo, sigue sin redirigir.
 */
async function applyRedirects(request: NextRequest): Promise<Response | null> {
  if (request.method !== 'GET' && request.method !== 'HEAD') return null;
  const source = redirectSource();
  if (!source) return null;
  const pathname = safeDecode(request.nextUrl.pathname);
  if (isExcluded(pathname)) return null;
  try {
    const matcher = await source.current();
    const match = matcher?.match(pathname);
    if (!match) return null;
    if (GONE_STATUS_CODES.includes(match.status))
      return goneResponse(match.status, localeOf(pathname));
    const target = withQuery(match.target, request.nextUrl.search, match.preserveQuery);
    const url = new URL(target, request.url);
    // Una regla que apunta a la misma URL no redirige (evita un bucle en el navegador).
    if (url.href === request.nextUrl.href) return null;
    return NextResponse.redirect(url, match.status);
  } catch {
    return null;
  }
}

/**
 * Proxy de Next.js (antes "middleware"). En cada petición de página:
 *  1. Aplica las redirecciones del panel SEO (301/302/307/308) o responde 410/451, sin redeploy.
 *  2. Marca si la petición es de un panel (`SURFACE_HEADER`): el diseño raíz no pinta entonces el encabezado ni el pie del
 *     sitio. Se pone siempre (pisa la que mande el cliente); next-intl la reenvía con las demás cabeceras de la petición.
 *  3. Resuelve el idioma de la URL (/es, /en) y redirige las rutas sin prefijo.
 *
 * La sesión es el token de la API (cookie httpOnly `cc_session`): aquí no se toca.
 */
export default async function proxy(request: NextRequest) {
  const redirect = await applyRedirects(request);
  if (redirect) return redirect;

  request.headers.set(SURFACE_HEADER, surfaceOf(safeDecode(request.nextUrl.pathname)));
  return handleI18nRouting(request);
}

export const config = {
  // Páginas: no incluye API, recursos de Next, archivos estáticos ni las herramientas de desarrollo.
  matcher: ['/((?!api|auth|_next|_vercel|dev|.*\\..*).*)'],
};
