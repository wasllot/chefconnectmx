import { isIP } from 'node:net';
import { headers } from 'next/headers';
import type { ClientIpProvider } from './api-client';

/**
 * IP del visitante a partir de las cabeceras que pone el proxy delante de Next (nginx en Plesk): primero `X-Real-IP`
 * (la dirección que vio el proxy, no la manda el navegador) y, si falta, el último salto de `X-Forwarded-For` (el que
 * agrega el proxy; los anteriores los puede inventar el cliente).
 */
export function clientIpFromHeaders(get: (name: string) => string | null): string | null {
  const real = get('x-real-ip')?.trim();
  if (real && isIP(real) !== 0) return real;
  const last = get('x-forwarded-for')
    ?.split(',')
    .map((hop) => hop.trim())
    .filter(Boolean)
    .at(-1);
  return last && isIP(last) !== 0 ? last : null;
}

/**
 * IP del visitante de la petición actual. Fuera de una petición, o dentro de una caché (`unstable_cache` no permite
 * leer cabeceras), no hay IP: `null`, y la llamada sale sin reenviarla.
 */
export const nextClientIpProvider: ClientIpProvider = async () => {
  try {
    const store = await headers();
    return clientIpFromHeaders((name) => store.get(name));
  } catch {
    return null;
  }
};
