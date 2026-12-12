import 'server-only';
import { loadConfig, type AppConfig } from '@/config/env';
import type { ApiContainer } from './api/api-container';
import type { AppContainer } from './app-container';

export type { AppContainer, DevTools } from './app-container';

declare global {
  var __chefconnectConfig: AppConfig | undefined;
  var __chefconnectApiContainer: Promise<ApiContainer> | undefined;
  /** Módulo con el que se armó el contenedor (en desarrollo, para rearmarlo si el hot-reload lo cambió). */
  var __chefconnectApiModule: unknown;
}

/**
 * Raíz de composición: arma el contenedor HTTP, con el que el front habla con la API de Laravel (docs/API.md).
 * `API_URL` es obligatoria: sin ella `loadConfig` falla con un mensaje claro.
 *
 * Se conserva en `globalThis` para sobrevivir al hot-reload de Next.
 */
export async function getContainer(): Promise<AppContainer> {
  const config = (globalThis.__chefconnectConfig ??= loadConfig());

  // En desarrollo, si el hot-reload cambió un adaptador (un método nuevo), el módulo es otro: se rearma el contenedor para
  // no seguir usando las clases viejas hasta reiniciar el servidor. En producción el módulo nunca cambia.
  if (process.env.NODE_ENV === 'development') {
    const current = await import('./api/api-container');
    if (globalThis.__chefconnectApiModule !== current) {
      globalThis.__chefconnectApiModule = current;
      globalThis.__chefconnectApiContainer = undefined;
    }
  }

  globalThis.__chefconnectApiContainer ??= import('./api/api-container')
    .then(async ({ createApiContainer }) => {
      const { nextTokenProvider } = await import('./api/next-token-provider');
      const { nextClientIpProvider } = await import('./api/next-client-ip');
      return createApiContainer(config, {
        tokenProvider: nextTokenProvider,
        clientIpProvider: nextClientIpProvider,
      });
    })
    .catch((error: unknown) => {
      // No se conserva un arranque fallido: la siguiente petición lo reintenta.
      globalThis.__chefconnectApiContainer = undefined;
      throw error;
    });
  // Cada llamada devuelve el contenedor con las reglas vigentes de `GET /meta` (en caché unos minutos).
  return (await globalThis.__chefconnectApiContainer).get();
}
