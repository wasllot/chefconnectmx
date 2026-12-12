import { expect, type Page } from '@playwright/test';
import { DEMO_PASSWORD } from './env';

/** Inicia sesión por el formulario (`/es/login`) y espera a salir de él. */
export async function login(page: Page, email: string, password = DEMO_PASSWORD): Promise<void> {
  await page.goto('/es/login');
  await page.getByLabel('Correo electrónico').fill(email);
  await page.getByLabel('Contraseña').fill(password);
  await page.getByRole('button', { name: 'Entrar' }).click();
  await expect(page).not.toHaveURL(/\/login/);
}
