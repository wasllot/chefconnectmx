import { defineConfig, devices } from '@playwright/test';
import { E2E } from './e2e/support/env';

/**
 * Pruebas de punta a punta (docs/E2E.md): `npm run e2e`. El `globalSetup` rehace la base `chefconnect_test_e2e`, levanta
 * la API de E2E (8001) y el front compilado (3100), y los apaga al terminar. No usan la base ni los servidores de
 * desarrollo. Se corren con el Chrome instalado (`channel: 'chrome'`): no se descargan navegadores.
 */
export default defineConfig({
  testDir: './e2e',
  // Lighthouse tiene su propia configuración (`npm run lighthouse`).
  testIgnore: ['lighthouse/**'],
  outputDir: '.e2e/results',
  globalSetup: './e2e/global-setup.ts',
  fullyParallel: true,
  // El servidor de PHP de la API atiende una petición a la vez: más trabajadores solo hacen cola.
  workers: 3,
  retries: 0,
  forbidOnly: Boolean(process.env['CI']),
  timeout: 90_000,
  expect: { timeout: 15_000 },
  reporter: [
    ['list'],
    ['html', { outputFolder: '.e2e/report', open: 'never' }],
    ['json', { outputFile: '.e2e/results.json' }],
  ],
  use: {
    baseURL: E2E.baseUrl,
    channel: 'chrome',
    locale: 'es-MX',
    timezoneId: 'America/Mexico_City',
    trace: 'retain-on-failure',
    screenshot: 'only-on-failure',
  },
  projects: [
    // Inicia sesión una vez por rol y guarda la sesión en `.e2e/auth/` (la reutilizan los demás proyectos).
    { name: 'setup', testMatch: /setup[\\/].*\.setup\.ts$/ },
    {
      name: 'desktop',
      dependencies: ['setup'],
      use: {
        ...devices['Desktop Chrome'],
        channel: 'chrome',
        viewport: { width: 1440, height: 900 },
      },
    },
    {
      name: 'mobile',
      dependencies: ['setup'],
      use: { ...devices['Pixel 7'], channel: 'chrome' },
    },
  ],
});
