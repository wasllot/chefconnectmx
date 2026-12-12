import 'server-only';
import { cache } from 'react';
import { cookies } from 'next/headers';
import type { Actor, UserRole } from '@/application/actor';
import type { IdentityProvider, SessionUser } from '@/application/ports/identity';
import type { Locale } from '@/domain/shared/types';
import type { CookieJar } from '@/infrastructure/auth/cookie-jar';
import { getContainer } from '@/infrastructure/container';
import { redirect } from '@/i18n/navigation';

/** Adapta las cookies de la petición de Next.js al contrato que usan los proveedores de identidad. */
async function nextCookieJar(): Promise<CookieJar> {
  const store = await cookies();
  return {
    getAll: () => store.getAll().map(({ name, value }) => ({ name, value })),
    get: (name) => store.get(name)?.value,
    // Solo se puede escribir desde Server Actions y Route Handlers (no durante el render).
    set: (name, value, options) => store.set(name, value, options),
    delete: (name) => store.delete(name),
  };
}

export async function getIdentity(): Promise<IdentityProvider> {
  const container = await getContainer();
  return container.identityFor(await nextCookieJar());
}

/** Persona con sesión, o `null`. Se consulta una sola vez por petición. */
export const getSessionUser = cache(async (): Promise<SessionUser | null> => {
  const identity = await getIdentity();
  return identity.currentUser();
});

/** Exige sesión (y, opcionalmente, un rol); si no, redirige a iniciar sesión y regresa después. */
export async function requireUser(
  locale: Locale,
  nextPath: string,
  roles?: ReadonlyArray<SessionUser['role']>,
): Promise<SessionUser> {
  const user = await getSessionUser();
  if (!user) redirect({ href: { pathname: '/login', query: { next: nextPath } }, locale });
  if (user && roles && !roles.includes(user.role)) redirect({ href: '/', locale });
  return user as SessionUser;
}

export const toActor = (user: SessionUser): Actor => ({ userId: user.id, role: user.role });

/** Pantalla de inicio de cada rol (al iniciar sesión sin un destino pedido, o al abrir el login con sesión abierta). */
const HOME_BY_ROLE = {
  diner: '/bookings',
  ally: '/ally',
  admin: '/admin',
  editor: '/admin/cms',
} as const satisfies Record<UserRole, string>;

export const homeForRole = (role: UserRole): string => HOME_BY_ROLE[role];
