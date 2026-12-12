import 'server-only';
import { after } from 'next/server';
import type { Locale } from '@/domain/shared/types';
import { getContainer } from '@/infrastructure/container';

export interface NotFoundReport {
  /** Ruta pedida, con prefijo de idioma y sin query (`/es/nosotros-viejo`). */
  readonly path: string;
  readonly locale: Locale | null;
  /** Cabecera `Referer` tal cual (la API guarda solo el host). */
  readonly referrer: string | null;
}

async function send(report: NotFoundReport): Promise<void> {
  try {
    const { seo } = await getContainer();
    await seo.reportNotFound({
      path: report.path.split(/[?#]/, 1)[0] || '/',
      locale: report.locale,
      referrer: report.referrer,
    });
  } catch {
    // Mejor esfuerzo: el monitor de 404 nunca afecta a la página.
  }
}

/**
 * Reporta una página no encontrada al monitor de 404 de la API (`POST /cms/not-found` con `X-Internal-Key`). Es de mejor
 * esfuerzo: nunca lanza ni retrasa la respuesta de la página (se envía con `after()`, cuando la respuesta ya salió, con
 * un tiempo límite de 1.5 s). Fuera de una petición (pruebas, scripts) se envía directamente.
 *
 * Contrato entre el builder (F2, que lo llama cuando una ruta no existe) y el módulo SEO (F3, que lo implementa).
 */
export async function reportNotFound(report: NotFoundReport): Promise<void> {
  try {
    after(() => send(report));
  } catch {
    void send(report);
  }
}
