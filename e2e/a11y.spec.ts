import { expectAccessible } from './support/a11y';
import { authFile } from './support/env';
import { openScreen, test } from './support/fixtures';
import { menuScreens, publicPages } from './support/pages';
import { openCmsEditor } from './support/panels';

/**
 * Accesibilidad con axe (WCAG 2.2 AA): falla ante violaciones `serious` o `critical` en el sitio público y en las
 * pantallas principales de administración, del aliado y del editor de contenido. Las menores quedan en el reporte.
 */

test.describe('accesibilidad: sitio público', () => {
  for (const { name, path } of publicPages()) {
    test(`${name}: ${path}`, async ({ page }, testInfo) => {
      await openScreen(page, path);
      await expectAccessible(page, testInfo);
    });
  }
});

test.describe('accesibilidad: administración', () => {
  test.use({ storageState: authFile('admin') });
  for (const path of menuScreens('admin', 'admin')) {
    test(path, async ({ page }, testInfo) => {
      await openScreen(page, path);
      await expectAccessible(page, testInfo);
    });
  }
});

test.describe('accesibilidad: aliado', () => {
  test.use({ storageState: authFile('ally') });
  for (const path of ['/es/ally', ...menuScreens('ally', 'ally')]) {
    test(path, async ({ page }, testInfo) => {
      await openScreen(page, path);
      await expectAccessible(page, testInfo);
    });
  }
});

test.describe('accesibilidad: edición de contenido', () => {
  test.use({ storageState: authFile('editor') });
  for (const path of menuScreens('admin', 'editor')) {
    test(path, async ({ page }, testInfo) => {
      await openScreen(page, path);
      await expectAccessible(page, testInfo);
    });
  }

  test('editor visual de una página', async ({ page }, testInfo) => {
    await openCmsEditor(page);
    // Defectos de Puck 0.24.2 (dependencia, versión fija) que no se pueden corregir sin parchar la librería. Se excluyen
    // esos elementos y nada más: el resto del editor (barra, diálogos, campos, lienzo como iframe) sí se audita. Detalle y
    // seguimiento en docs/E2E.md («Exclusiones de axe»).
    await expectAccessible(page, testInfo, [
      {
        selector: '[class*="_ViewportControls-zoomSelect_"]',
        reason: 'Puck: el selector de zoom de la vista previa no tiene etiqueta (select-name).',
      },
      {
        selector: '[class*="_Loader_"]',
        reason:
          'Puck: su indicador de carga es un <span> con aria-label y sin rol (aria-prohibited-attr).',
      },
      {
        selector: ['#preview-frame', '[data-puck-component]'],
        reason:
          'Puck: cada bloque del lienzo va envuelto en un botón arrastrable que contiene los enlaces y botones del ' +
          'bloque (nested-interactive). El contenido del lienzo es la página misma y se audita en su URL pública.',
      },
    ]);
  });
});
