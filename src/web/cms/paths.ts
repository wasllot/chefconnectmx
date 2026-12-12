import { LOCALES, type Locale } from '@/domain/shared/types';
import { EDITABLE_PATHS, EMBED_HOSTS, RESERVED_SEGMENTS } from './catalog';

/**
 * Rutas y enlaces del CMS (docs/API-CMS.md §1.1). Funciones puras: las usan el editor (cliente), el render público y las
 * Server Actions. La API vuelve a validar todo.
 */

const SEGMENT = /^[a-z0-9]+(?:-[a-z0-9]+)*$/;
export const MAX_PATH_LENGTH = 190;
export const MAX_PATH_SEGMENTS = 4;

/** Normalización tolerante (igual que la API): sin query ni fragmento, minúsculas, una barra, sin barra final. */
export function normalizePagePath(raw: string): string {
  const withoutQuery = raw.trim().split(/[?#]/, 1)[0] ?? '';
  const value = `/${withoutQuery.replace(/\\/g, '/').toLowerCase().replace(/^\/+/, '')}`.replace(
    /\/+/g,
    '/',
  );
  return value === '/' ? '/' : value.replace(/\/+$/, '');
}

export type PagePathCheck =
  | { readonly ok: true; readonly path: string }
  | {
      readonly ok: false;
      readonly reason: 'invalid_path' | 'reserved_path';
      readonly segment?: string;
    };

/**
 * Valida una ruta de página como la API: segmentos `a-z0-9` con guiones, hasta 4 niveles y 190 caracteres; el primer
 * segmento no puede ser reservado, salvo las rutas exactas de `editablePaths` (páginas en código que el CMS reemplaza).
 */
export function checkPagePath(raw: string): PagePathCheck {
  if (raw.trim() === '' || /[?#]/.test(raw)) return { ok: false, reason: 'invalid_path' };
  const path = normalizePagePath(raw);
  if (path === '/') return { ok: true, path };
  if (path.length > MAX_PATH_LENGTH) return { ok: false, reason: 'invalid_path' };
  const segments = path.slice(1).split('/');
  if (segments.length > MAX_PATH_SEGMENTS) return { ok: false, reason: 'invalid_path' };
  if (segments.some((segment) => segment.length > 80 || !SEGMENT.test(segment))) {
    return { ok: false, reason: 'invalid_path' };
  }
  if (EDITABLE_PATHS.has(path)) return { ok: true, path };
  if (RESERVED_SEGMENTS.has(segments[0]!)) {
    return { ok: false, reason: 'reserved_path', segment: segments[0]! };
  }
  return { ok: true, path };
}

/** Ruta de página a partir de los segmentos de la URL (`['nosotros', 'equipo']` → `/nosotros/equipo`). */
export const pathFromSegments = (segments: readonly string[]): string =>
  segments.length === 0 ? '/' : normalizePagePath(`/${segments.map(safeDecode).join('/')}`);

function safeDecode(segment: string): string {
  try {
    return decodeURIComponent(segment);
  } catch {
    return segment;
  }
}

/** Ruta pública con prefijo de idioma (`/es`, `/es/nosotros`). */
export const publicPath = (locale: Locale, path: string): string =>
  `/${locale}${path === '/' ? '' : path}`;

/**
 * Ruta pública de la traducción a `locale` de una página publicada en otro idioma (con sus `alternates`), o `null` si no
 * tiene traducción a ese idioma o la traducción usa la misma ruta (entonces no hay a dónde redirigir).
 */
export function translationPath(
  locale: Locale,
  path: string,
  alternates: readonly { readonly locale: Locale; readonly path: string }[],
): string | null {
  const alternate = alternates.find((candidate) => candidate.locale === locale);
  return alternate && alternate.path !== path ? publicPath(locale, alternate.path) : null;
}

/** ¿La ruta es una página en código que el CMS puede reemplazar (`/faq`, `/legal/terms`)? */
export const isEditableCodePath = (path: string): boolean => EDITABLE_PATHS.has(path);

// ---- Enlaces ----------------------------------------------------------------------------------------------------------

const EXTERNAL = /^(https:|mailto:|tel:)/i;

/**
 * ¿Se puede guardar este enlace? Solo `https:`, `mailto:`, `tel:`, rutas del sitio (`/…`) y anclas (`#…`). Nunca
 * `http:`, `//host`, `javascript:`, `data:`…
 */
export function isSafeHref(href: string): boolean {
  const value = href.trim();
  if (value === '') return true;
  if (EXTERNAL.test(value)) return true;
  if (value.startsWith('//')) return false;
  if (value.startsWith('/') || value.startsWith('#')) return true;
  // Relativa sin esquema (`nosotros`): no debe parecer un esquema (`javascript:`).
  return !/^[a-z][a-z0-9+.-]*:/i.test(value);
}

/** Prefijo de idioma de una ruta (`/en/x` → `en`), o `null`. */
export function localeOfPath(href: string): Locale | null {
  const match = /^\/(es|en)(?=$|[/?#])/.exec(href);
  return match ? (match[1] as Locale) : null;
}

/**
 * Enlace de contenido listo para el componente `SmartLink` de las secciones, que agrega el idioma visitado a las rutas del
 * sitio. Las rutas se escriben sin prefijo (`/how-it-works`); si traen el del idioma visitado se le quita (para no
 * duplicarlo) y si traen el de otro idioma se respeta tal cual como URL absoluta.
 */
export function sectionHref(href: string, locale: Locale, siteOrigin: string): string {
  const value = href.trim();
  if (value === '' || EXTERNAL.test(value) || value.startsWith('#')) return value;
  const path = value.startsWith('/') ? value : `/${value}`;
  const prefixed = localeOfPath(path);
  if (!prefixed) return path;
  const rest = path.slice(prefixed.length + 1) || '/';
  if (prefixed === locale) return rest.startsWith('/') ? rest : `/${rest}`;
  return `${siteOrigin.replace(/\/$/, '')}${path}`;
}

/**
 * Enlace de HTML (texto enriquecido, globales pintados a mano): las rutas del sitio reciben el prefijo del idioma visitado,
 * salvo que ya traigan uno.
 */
export function localizeHref(href: string, locale: Locale): string {
  const value = href.trim();
  if (value === '' || EXTERNAL.test(value) || value.startsWith('#')) return value;
  const path = value.startsWith('/') ? value : `/${value}`;
  if (localeOfPath(path)) return path;
  if (path === '/') return `/${locale}`;
  // `/?x=1` y `/#y` cuelgan de la portada del idioma.
  if (/^\/[?#]/.test(path)) return `/${locale}${path.slice(1)}`;
  return `/${locale}${path}`;
}

/** ¿El enlace apunta al propio sitio? (Rutas relativas o los hosts propios.) */
export function isInternalHref(href: string, siteHosts: readonly string[] = []): boolean {
  const value = href.trim();
  if (value.startsWith('//')) return false;
  if (value.startsWith('/')) return true;
  if (value.startsWith('#')) return true;
  if (!/^https?:/i.test(value)) return !/^[a-z][a-z0-9+.-]*:/i.test(value);
  try {
    return siteHosts.includes(new URL(value).hostname.toLowerCase());
  } catch {
    return false;
  }
}

/** Solo YouTube sin cookies y Google Maps, por https (lista `embedHosts` del contrato). */
export function isEmbedAllowed(src: string): boolean {
  try {
    const url = new URL(src.trim());
    return url.protocol === 'https:' && EMBED_HOSTS.has(url.hostname.toLowerCase());
  } catch {
    return false;
  }
}

/** Ancla de sección (`#nuestra-historia`): minúsculas, números y guiones. Vacía = sin ancla. */
export const ANCHOR = /^[a-z][a-z0-9-]{0,63}$/;
export const cleanAnchor = (value: string | undefined): string | undefined =>
  value && ANCHOR.test(value) ? value : undefined;

export const isSiteLocale = (value: string): value is Locale =>
  (LOCALES as readonly string[]).includes(value);
