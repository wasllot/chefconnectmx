import { expect, type Page } from '@playwright/test';
import { CMS_PAGE } from '../stack/content';

/**
 * Abre desde la lista de Contenido (`/es/admin/cms`) el editor visual de la página que crea el arranque
 * (`/quienes-somos`) y espera a que Puck pinte el contenido dentro de su lienzo.
 */
export async function openCmsEditor(page: Page): Promise<void> {
  const list = await page.goto('/es/admin/cms');
  expect(list?.status(), 'HTTP de /es/admin/cms').toBe(200);
  const link = page.getByRole('link', { name: CMS_PAGE.title, exact: true });
  const href = await link.getAttribute('href');
  expect(href, 'enlace al editor').toMatch(/\/admin\/cms\/[0-9a-f-]{36}$/);

  const editor = await page.goto(href!);
  expect(editor?.status(), `HTTP de ${href}`).toBe(200);
  // El lienzo de Puck es un iframe con la página tal como se verá publicada.
  const canvas = page.frameLocator('iframe').first();
  await expect(canvas.getByText('Cocina privada con alma de Bahía de Banderas')).toBeVisible({
    timeout: 30_000,
  });
}
