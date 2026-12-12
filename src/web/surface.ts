/**
 * ¿La ruta es de un panel (administración o aliado) o del sitio público? Los paneles dibujan su propio marco a pantalla
 * completa, así que el diseño raíz no pinta el encabezado ni el pie del sitio (ni pide sus datos a la API).
 *
 * `proxy.ts` lo decide por la URL y se lo dice al diseño con la cabecera `SURFACE_HEADER` (la pone siempre, para que nadie
 * pueda mandarla desde fuera). Módulo puro: lo usan el proxy, el diseño y el guardián del cliente.
 */
export const SURFACE_HEADER = 'x-cc-surface';

export type Surface = 'panel' | 'site';

/**
 * Paneles: `/admin/**` y `/ally/**`, con o sin prefijo de idioma. `/ally/apply` (la solicitud de alta) es del sitio público
 * y conserva su encabezado y su pie.
 */
export function isPanelPath(pathname: string): boolean {
  const segments = pathname.toLowerCase().split('/').filter(Boolean);
  const [first, second, third] = segments;
  const [section, sub] = first === 'es' || first === 'en' ? [second, third] : [first, second];
  return section === 'admin' || (section === 'ally' && sub !== 'apply');
}

export const surfaceOf = (pathname: string): Surface => (isPanelPath(pathname) ? 'panel' : 'site');
