import { cookies } from 'next/headers';
import type { TokenProvider } from './api-client';
import { SESSION_COOKIE } from './api-identity-provider';

/**
 * Token de la sesión de la petición actual, de la cookie httpOnly `cc_session`. Se lee en cada llamada (el contenedor
 * vive todo el proceso, la cookie es de cada petición). Solo funciona dentro de una petición de Next.js.
 */
export const nextTokenProvider: TokenProvider = async () =>
  (await cookies()).get(SESSION_COOKIE)?.value ?? null;
