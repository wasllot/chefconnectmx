import { hasLocale } from 'next-intl';
import { getRequestConfig } from 'next-intl/server';
import { routing } from './routing';

/**
 * Los textos viven en `messages/{idioma}.json` (sitio público y reglas comunes) y, por área, en
 * `messages/{idioma}/{área}.json` (`cms`: builder, páginas y medios; `seo`: módulo SEO, redirecciones y 404; `panel`: paneles de
 * aliado y administración). Cada archivo de área tiene una sola clave raíz con su nombre, así varias personas pueden editar
 * textos de áreas distintas sin pisarse.
 */
export const MESSAGE_AREAS = ['cms', 'seo', 'panel'] as const;

export default getRequestConfig(async ({ requestLocale }) => {
  const requested = await requestLocale;
  const locale = hasLocale(routing.locales, requested) ? requested : routing.defaultLocale;
  const base = (await import(`../../messages/${locale}.json`)).default;
  const areas = await Promise.all(
    MESSAGE_AREAS.map(
      async (area) => (await import(`../../messages/${locale}/${area}.json`)).default,
    ),
  );
  return {
    locale,
    messages: Object.assign({}, base, ...areas),
  };
});
