import { defineRouting } from 'next-intl/routing';
import { DEFAULT_LOCALE, LOCALES } from '@/domain/shared/types';

/**
 * Cada página existe en /es/ y /en/ con URL propia (RF-20). El idioma siempre va en la URL
 * (nunca solo en una cookie) para que Google indexe ambas versiones con hreflang.
 */
export const routing = defineRouting({
  locales: LOCALES,
  defaultLocale: DEFAULT_LOCALE,
  localePrefix: 'always',
});
