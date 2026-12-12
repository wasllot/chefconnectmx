import 'server-only';
import type { Metadata } from 'next';
import { getContainer } from '@/infrastructure/container';

/** Nombre de la etiqueta `<meta>` de cada buscador que no tiene campo propio en el `Metadata` de Next. */
const META_NAMES: Readonly<Record<string, string>> = {
  bing: 'msvalidate.01',
  pinterest: 'p:domain_verify',
  facebook: 'facebook-domain-verification',
};

/**
 * Códigos de verificación de buscadores de los ajustes SEO, para el `<head>` de todas las páginas (Google Search
 * Console, Bing Webmaster Tools…). `undefined` si no hay códigos o si la API no respondió: nunca lanza.
 */
export async function seoVerification(): Promise<Metadata['verification'] | undefined> {
  try {
    const { seo } = await getContainer();
    const { verification } = await seo.publicSettings();
    const codes = Object.entries(verification).filter(([, code]) => code.trim() !== '');
    if (codes.length === 0) return undefined;
    const other: Record<string, string> = {};
    let google: string | undefined;
    let yandex: string | undefined;
    for (const [engine, code] of codes) {
      if (engine === 'google') google = code.trim();
      else if (engine === 'yandex') yandex = code.trim();
      else other[META_NAMES[engine] ?? `${engine}-site-verification`] = code.trim();
    }
    return {
      ...(google ? { google } : {}),
      ...(yandex ? { yandex } : {}),
      ...(Object.keys(other).length ? { other } : {}),
    };
  } catch {
    return undefined;
  }
}
