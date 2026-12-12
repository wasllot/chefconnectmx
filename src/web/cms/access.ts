import 'server-only';
import type { CmsGateway } from '@/application/ports/cms';
import type { SessionUser } from '@/application/ports/identity';
import { getContainer } from '@/infrastructure/container';
import { getSessionUser } from '@/web/session';
import { failure, type ActionResult } from './action-result';

/** Roles que administran contenido, medios y SEO (docs/PLAN-PLATAFORMA-PREMIUM.md §1.1). */
export const CMS_ROLES = ['admin', 'editor'] as const;

export const canEditContent = (user: SessionUser | null): user is SessionUser =>
  user !== null && (user.role === 'admin' || user.role === 'editor');

/**
 * Primera línea de cada Server Action y Route Handler del CMS: sesión con rol `editor` o `admin`. La API vuelve a
 * autorizar con el token de la sesión, que nunca sale del servidor.
 */
export async function cmsAccess(): Promise<
  | { readonly ok: true; readonly cms: CmsGateway; readonly user: SessionUser }
  | { readonly ok: false; readonly result: ActionResult<never> }
> {
  const user = await getSessionUser();
  if (!canEditContent(user)) return { ok: false, result: failure('forbidden') };
  const { cms } = await getContainer();
  return { ok: true, cms, user };
}
