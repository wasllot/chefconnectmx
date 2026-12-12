import 'server-only';
import type { SessionUser } from '@/application/ports/identity';
import type { StudioView } from '@/application/ports/studio';
import type { StudioReadiness } from '@/application/use-cases';
import type { Locale } from '@/domain/shared/types';
import { redirect } from '@/i18n/navigation';
import { getContainer } from '@/infrastructure/container';
import { requireUser } from '../session';

/**
 * Guardia de las pantallas del panel del aliado: exige sesión de aliado y un perfil aprobado (u oculto por el
 * equipo). Si todavía no es aliado aprobado, lo lleva a su solicitud de alta, como antes.
 */
export async function requireStudio(
  locale: Locale,
  path: string,
): Promise<{
  readonly user: SessionUser;
  readonly view: StudioView;
  readonly readiness: StudioReadiness;
}> {
  const user = await requireUser(locale, path, ['ally']);
  const { studio } = await getContainer();
  const found = await studio.getWithReadiness(user.id);
  if (!found || (found.view.status !== 'approved' && found.view.status !== 'hidden'))
    redirect({ href: '/ally/apply', locale });
  return { user, view: found!.view, readiness: found!.readiness };
}
