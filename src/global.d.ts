import type { routing } from '@/i18n/routing';
import type messages from '../messages/es.json';
import type cmsMessages from '../messages/es/cms.json';
import type panelMessages from '../messages/es/panel.json';
import type seoMessages from '../messages/es/seo.json';

// Tipos estrictos para las traducciones: una clave inexistente no compila. Incluye los archivos por área (`messages/es/*.json`).
declare module 'next-intl' {
  interface AppConfig {
    Locale: (typeof routing.locales)[number];
    Messages: typeof messages & typeof cmsMessages & typeof seoMessages & typeof panelMessages;
  }
}
