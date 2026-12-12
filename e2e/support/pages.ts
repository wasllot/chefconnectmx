import { visibleNav, type PanelArea } from '../../src/components/panel/nav-config';
import type { UserRole } from '../../src/application/actor';
import { MARIANA } from './env';

export type Locale = 'es' | 'en';

export interface PublicPage {
  readonly name: string;
  readonly path: string;
  readonly locale: Locale;
}

/** Páginas públicas del humo y de axe: las mismas en es y en, más la página del CMS (solo existe en español). */
export function publicPages(): PublicPage[] {
  const perLocale = (locale: Locale): PublicPage[] =>
    [
      ['portada', ''],
      ['catálogo', '/allies'],
      ['perfil', `/${MARIANA.type}/${MARIANA.slug}`],
      ['cómo funciona', '/how-it-works'],
      ['garantía', '/guarantee'],
      ['verificación', '/verification'],
      ['preguntas frecuentes', '/faq'],
      ['zona', '/zones/sayulita'],
      ['ocasión', '/occasions/christmas'],
      ['iniciar sesión', '/login'],
      ['registro', '/register'],
    ].map(([name, path]) => ({ name: `${name} (${locale})`, path: `/${locale}${path}`, locale }));
  return [
    ...perLocale('es'),
    ...perLocale('en'),
    { name: 'página del CMS (es)', path: '/es/quienes-somos', locale: 'es' },
  ];
}

/**
 * Pantallas del menú de un panel para un rol, tomadas de la misma configuración que pinta la barra lateral
 * (`src/components/panel/nav-config.ts`): si el menú cambia, las pruebas lo siguen.
 */
export function menuScreens(area: PanelArea, role: UserRole): string[] {
  return visibleNav(area, role).flatMap((group) => group.items.map((item) => `/es${item.href}`));
}
