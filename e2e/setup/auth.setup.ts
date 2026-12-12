import { expect, test as setup } from '@playwright/test';
import { ACCOUNTS, authFile, type Role } from '../support/env';
import { login } from '../support/session';

/** Pantalla a la que llega cada rol al iniciar sesión (`homeForRole` en src/web/session.ts; `/ally` abre «Hoy»). */
const HOME: Record<Role, RegExp> = {
  admin: /\/es\/admin$/,
  editor: /\/es\/admin\/cms$/,
  ally: /\/es\/ally(\/today)?$/,
  diner: /\/es\/bookings$/,
};

for (const role of Object.keys(ACCOUNTS) as Role[]) {
  setup(`inicia sesión como ${role}`, async ({ page }) => {
    await login(page, ACCOUNTS[role]);
    await expect(page).toHaveURL(HOME[role]);
    await page.context().storageState({ path: authFile(role) });
  });
}
