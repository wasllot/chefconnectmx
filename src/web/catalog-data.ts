import 'server-only';
import { cache } from 'react';
import { getContainer } from '@/infrastructure/container';

/**
 * Zonas del catálogo, UNA sola llamada a `GET /catalog/zones` por petición: la portada, el pie, el catálogo, las landings de
 * zona y los bloques del CMS las piden en el mismo render. `cache` de React comparte el resultado dentro de la petición (fuera
 * de un render, p. ej. en un Route Handler, simplemente llama a la API).
 */
export const listZones = cache(async () => {
  const { catalog } = await getContainer();
  return catalog.listZones();
});
