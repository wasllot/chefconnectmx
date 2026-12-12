import { defineConfig } from '@playwright/test';
import { E2E } from './e2e/support/env';

/**
 * Presupuestos de Lighthouse (docs/E2E.md): `npm run lighthouse`. Usa el mismo arranque que las E2E (base rehecha, API
 * de E2E en 8001 y front compilado en 3100) y deja los reportes HTML en `.e2e/lighthouse/`. Una auditoría a la vez: en
 * paralelo se estorban y los números no sirven.
 */
export default defineConfig({
  testDir: './e2e/lighthouse',
  outputDir: '.e2e/lighthouse/results',
  globalSetup: './e2e/global-setup.ts',
  workers: 1,
  fullyParallel: false,
  retries: 0,
  timeout: 480_000,
  reporter: [['list']],
  use: { baseURL: E2E.baseUrl },
  projects: [{ name: 'lighthouse' }],
});
