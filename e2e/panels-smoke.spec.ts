import type { Page, TestInfo } from '@playwright/test';
import { authFile } from './support/env';
import { expect, openScreen, test } from './support/fixtures';
import { menuScreens } from './support/pages';
import { openCmsEditor } from './support/panels';

/**
 * Humo de los paneles: cada rol encuentra en su menú todas sus pantallas y cada una abre (200, `h1`, `<title>`) sin
 * errores de consola. El menú esperado sale de la misma configuración que pinta la barra lateral.
 */

/** El menú completo: la barra lateral en escritorio; en móvil, el cajón que abre «Más» en la barra inferior. */
async function openMenu(page: Page, testInfo: TestInfo) {
  if (testInfo.project.use.isMobile) {
    await page
      .getByRole('navigation', { name: 'Secciones principales' })
      .getByRole('button', { name: 'Más' })
      .click();
  }
  const menu = page.getByRole('navigation', { name: 'Secciones', exact: true });
  await expect(menu).toBeVisible();
  return menu;
}

async function walkMenu(page: Page, testInfo: TestInfo, home: string, screens: readonly string[]) {
  await openScreen(page, home);
  const menu = await openMenu(page, testInfo);
  const links = await menu
    .getByRole('link')
    .evaluateAll((anchors) => anchors.map((a) => new URL((a as HTMLAnchorElement).href).pathname));
  expect(links, 'pantallas del menú').toEqual(screens);
  for (const path of screens) {
    await test.step(path, () => openScreen(page, path));
  }
}

test.describe('administración', () => {
  test.use({ storageState: authFile('admin') });
  test('recorre todas las pantallas de su menú', async ({ page, consoleErrors }, testInfo) => {
    await walkMenu(page, testInfo, '/es/admin', menuScreens('admin', 'admin'));
    expect(consoleErrors, 'errores de consola').toEqual([]);
  });
});

test.describe('aliada', () => {
  test.use({ storageState: authFile('ally') });
  test('recorre todas las pantallas de su menú', async ({ page, consoleErrors }, testInfo) => {
    await walkMenu(page, testInfo, '/es/ally', menuScreens('ally', 'ally'));
    expect(consoleErrors, 'errores de consola').toEqual([]);
  });
});

test.describe('edición de contenido', () => {
  test.use({ storageState: authFile('editor') });
  test('ve solo Contenido, Medios y SEO, y abre el editor visual', async ({
    page,
    consoleErrors,
  }, testInfo) => {
    await walkMenu(page, testInfo, '/es/admin/cms', menuScreens('admin', 'editor'));
    await test.step('editor visual de una página', () => openCmsEditor(page));
    expect(consoleErrors, 'errores de consola').toEqual([]);
  });
});
