import 'server-only';
import type { SessionUser } from '@/application/ports/identity';
import type { Locale } from '@/domain/shared/types';
import { requireUser, getSessionUser } from '../session';

/** Roles que usan el módulo SEO: `editor` (contenido, medios y SEO) y `admin`. */
export const SEO_ROLES = ['admin', 'editor'] as const satisfies ReadonlyArray<SessionUser['role']>;

/**
 * Exige sesión con rol de SEO para ver una pantalla del panel SEO. Plantillas y ajustes son solo de `admin`
 * (docs/API-CMS.md §5): con `adminOnly` un editor vuelve al resumen SEO.
 */
export async function requireSeoUser(
  locale: Locale,
  path: string,
  options: { readonly adminOnly?: boolean } = {},
): Promise<SessionUser> {
  return requireUser(locale, path, options.adminOnly ? ['admin'] : SEO_ROLES);
}

/**
 * Para Server Actions: la persona con sesión si puede usar el módulo SEO (o solo `admin`), o `null`. La acción
 * responde `forbidden` sin tocar nada; la API vuelve a verificar el rol.
 */
export async function seoActionUser(
  options: { readonly adminOnly?: boolean } = {},
): Promise<SessionUser | null> {
  const user = await getSessionUser();
  if (!user) return null;
  if (options.adminOnly) return user.role === 'admin' ? user : null;
  return (SEO_ROLES as readonly string[]).includes(user.role) ? user : null;
}
