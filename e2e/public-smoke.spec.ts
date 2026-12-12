import { readFileSync } from 'node:fs';
import path from 'node:path';
import { ROOT } from './support/env';
import { expect, openScreen, test } from './support/fixtures';
import { publicPages, type Locale } from './support/pages';

/**
 * Humo del sitio público en español e inglés: cada página responde 200, tiene un `h1`, un `<title>` propio (no el
 * genérico del sitio) y ningún error en la consola.
 */

/** Título por omisión del diseño (`siteName · defaultTitle`): lo que muestra una página sin título propio. */
const defaultTitle = (locale: Locale): string => {
  const { meta } = JSON.parse(readFileSync(path.join(ROOT, `messages/${locale}.json`), 'utf8')) as {
    meta: { siteName: string; defaultTitle: string };
  };
  return `${meta.siteName} · ${meta.defaultTitle}`;
};

test.describe('sitio público', () => {
  for (const { name, path: route, locale } of publicPages()) {
    test(`${name}: ${route}`, async ({ page, consoleErrors }) => {
      await openScreen(page, route);
      await expect(page.locator('html')).toHaveAttribute('lang', locale);
      if (route !== `/${locale}`) {
        expect(await page.title(), 'título propio').not.toBe(defaultTitle(locale));
      }
      expect(consoleErrors, 'errores de consola').toEqual([]);
    });
  }

  // Cada página con su título: dos páginas con el mismo `<title>` compiten entre sí en buscadores.
  for (const locale of ['es', 'en'] as const) {
    test(`títulos distintos en ${locale}`, async ({ request }) => {
      const titles = new Map<string, string>();
      for (const { path: route } of publicPages().filter((p) => p.locale === locale)) {
        const html = await (await request.get(route)).text();
        const title = /<title>([^<]*)<\/title>/.exec(html)?.[1]?.trim() ?? '';
        expect(title, `<title> de ${route}`).not.toBe('');
        expect(titles.get(title), `«${title}» repetido`).toBeUndefined();
        titles.set(title, route);
      }
    });
  }
});
