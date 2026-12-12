import { test as base, expect, type Page } from '@playwright/test';

/**
 * Registra los errores de consola y las excepciones sin atrapar de una página. Se devuelve el arreglo vivo: la prueba lo
 * revisa cuando ya terminó lo que quería probar.
 */
export function watchConsole(page: Page): string[] {
  const errors: string[] = [];
  page.on('console', (message) => {
    if (message.type() !== 'error') return;
    const where = message.location().url;
    errors.push(where ? `${message.text()} (${where})` : message.text());
  });
  page.on('pageerror', (error) => errors.push(`Excepción sin atrapar: ${error.message}`));
  return errors;
}

/** `test` del proyecto: agrega `consoleErrors`, los errores de consola de `page` durante la prueba. */
export const test = base.extend<{ consoleErrors: string[] }>({
  consoleErrors: async ({ page }, provide) => {
    await provide(watchConsole(page));
  },
});

export { expect };

/**
 * Abre una ruta y comprueba lo mínimo de cualquier pantalla: HTTP 200, un `h1` visible y un `<title>`. Espera a que la red
 * se calme para que los errores de hidratación o de recursos alcancen a aparecer en la consola.
 */
export async function openScreen(page: Page, path: string): Promise<void> {
  const response = await page.goto(path);
  expect(response?.status(), `HTTP de ${path}`).toBe(200);
  await page.waitForLoadState('networkidle');
  await expect(page.locator('h1').first(), `h1 de ${path}`).toBeVisible();
  expect((await page.title()).trim(), `<title> de ${path}`).not.toBe('');
}
