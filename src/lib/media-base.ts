declare global {
  var __chefconnectMediaBase: string | undefined;
}

const trimSlashes = (url: string) => url.replace(/\/+$/, '');

/**
 * El contenedor HTTP anota aquí la base de las fotos públicas que le dijo la API (`GET /meta`). Se guarda en
 * `globalThis` porque Next puede empaquetar el servidor en varios módulos y todos deben ver el mismo valor.
 */
export function setMediaBaseUrl(url: string): void {
  globalThis.__chefconnectMediaBase = trimSlashes(url);
}

/**
 * Base de las URL de las fotos públicas (las sirve la API de Laravel). Orden: lo que informó la API → la variable
 * `NEXT_PUBLIC_MEDIA_BASE_URL` → `{API_URL}/storage/ally-media` (la ruta que documenta docs/API.md). `null` solo donde no
 * hay `API_URL` (p. ej. en el navegador); la variable pública existe por si un componente de cliente llega a necesitarla.
 */
export function apiMediaBaseUrl(): string | null {
  const apiUrl = process.env['API_URL'];
  if (!apiUrl) return null;
  const fromEnv = process.env.NEXT_PUBLIC_MEDIA_BASE_URL;
  return (
    globalThis.__chefconnectMediaBase ??
    (fromEnv ? trimSlashes(fromEnv) : `${trimSlashes(apiUrl)}/storage/ally-media`)
  );
}
