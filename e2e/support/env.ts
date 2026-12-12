import { readFileSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

/**
 * Constantes del entorno de E2E (docs/E2E.md). La API y el front de E2E corren en puertos propios y contra la base
 * `chefconnect_test_e2e`: nunca tocan la API (8000), el front (3000) ni la base de desarrollo.
 */
export const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');

export const E2E = {
  /** Base vacía que el arranque rehace en cada corrida (`migrate:fresh --seed` + `DemoDataSeeder`). */
  database: 'chefconnect_test_e2e',
  apiPort: 8001,
  frontPort: 3100,
  /** La API de Laravel de E2E (sin `/api/v1`). */
  apiUrl: 'http://127.0.0.1:8001',
  /** Donde escucha el front compilado (`next start`). */
  baseUrl: 'http://localhost:3100',
  /**
   * `APP_URL` del front: la configuración de producción exige https. El navegador entra por http://localhost, que Chrome
   * trata como contexto seguro (las cookies `secure` de la sesión funcionan igual).
   */
  appUrl: 'https://localhost:3100',
  /** Carpeta ignorada por git con reportes, bitácoras, sesiones guardadas y reportes de Lighthouse. */
  outputDir: path.join(ROOT, '.e2e'),
} as const;

/** Cuentas de `DemoDataSeeder` (backend/database/seeders/Demo/DemoCatalog.php). */
export const ACCOUNTS = {
  admin: 'admin@chefconnect.test',
  editor: 'editor@chefconnect.test',
  ally: 'mariana@chefconnect.test',
  diner: 'comensal@chefconnect.test',
} as const;
export type Role = keyof typeof ACCOUNTS;

/** La aliada del recorrido completo. */
export const MARIANA = { slug: 'mariana-ortega', type: 'chef', name: 'Mariana Ortega' } as const;

/** Sesión guardada de cada rol (la crea el proyecto `setup`). */
export const authFile = (role: Role): string => path.join(E2E.outputDir, 'auth', `${role}.json`);

/**
 * Contraseña común de las cuentas de demostración. Se lee de `DemoDataSeeder::DEMO_PASSWORD` para no duplicarla: si el
 * seeder la cambia, las pruebas la siguen.
 */
export const DEMO_PASSWORD: string = (() => {
  const seeder = readFileSync(
    path.join(ROOT, 'backend/database/seeders/DemoDataSeeder.php'),
    'utf8',
  );
  const match = /const DEMO_PASSWORD = '([^']+)'/.exec(seeder);
  if (!match?.[1]) throw new Error('No encontré DemoDataSeeder::DEMO_PASSWORD');
  return match[1];
})();
