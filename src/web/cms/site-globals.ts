import 'server-only';
import { cache } from 'react';
import type { Locale } from '@/domain/shared/types';
import { getContainer } from '@/infrastructure/container';
import { NO_GLOBALS, parseGlobal, type SiteGlobals } from './globals';

/**
 * Globales publicados del idioma (encabezado, pie, aviso, contacto) para el sitio público, una vez por petición. Si la API
 * falla o si un global no cumple el esquema, ese global es `null` y se pinta el contenido en código. Nunca lanza.
 */
export const loadSiteGlobals = cache(async (locale: Locale): Promise<SiteGlobals> => {
  try {
    const { cms } = await getContainer();
    const raw = await cms.publicGlobals(locale);
    return {
      header: parseGlobal('header', raw.header),
      footer: parseGlobal('footer', raw.footer),
      announcement: parseGlobal('announcement', raw.announcement),
      contact: parseGlobal('contact', raw.contact),
    };
  } catch (error) {
    console.error('[cms] no se pudieron leer los globales', error);
    return NO_GLOBALS;
  }
});
