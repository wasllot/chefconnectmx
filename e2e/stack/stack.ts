import { spawn, spawnSync, type ChildProcess } from 'node:child_process';
import { createWriteStream, existsSync, mkdirSync, readFileSync, rmSync } from 'node:fs';
import net from 'node:net';
import path from 'node:path';
import { E2E, ROOT } from '../support/env';
import { seedContent } from './content';

/**
 * Arranque del entorno de E2E (lo usan `npm run e2e` y `npm run lighthouse` desde su `globalSetup`):
 *
 *   1. Rehace la base `chefconnect_test_e2e` (`migrate:fresh --seed` + `DemoDataSeeder`), con una verificación previa de
 *      que Laravel de verdad apunta a esa base (nunca a la de desarrollo).
 *   2. Levanta la API de E2E en 127.0.0.1:8001 (servidor de PHP con OPcache, como en desarrollo).
 *   3. Crea por la API el contenido que los seeders no traen (página del CMS).
 *   4. Compila el front (`next build`) contra esa API y lo sirve con `next start -p 3100`.
 *
 * Variables opcionales: `E2E_SKIP_BUILD=1` reutiliza la compilación anterior (si existe) y `E2E_REUSE=1` usa una API y un
 * front de E2E que ya estén encendidos, sin rehacer la base (para escribir pruebas más rápido; no es reproducible).
 */

const LOG_DIR = path.join(E2E.outputDir, 'logs');
const BACKEND = path.join(ROOT, 'backend');
const NEXT_BIN = path.join(ROOT, 'node_modules/next/dist/bin/next');
/** `next build` compila en `.next` (`next dev` usa `.next/dev`, así que no se pisan). */
const DIST_DIR = path.join(ROOT, '.next');

/**
 * Entorno de la API de E2E. Las variables reales mandan sobre `backend/.env`:
 * - `CACHE_STORE=array`: la caché de archivos se comparte con la API de desarrollo (mismo `storage/`); en memoria queda
 *   aislada. Efecto: el límite de intentos (`throttle`) no persiste entre peticiones. Aquí todas las llamadas llegan desde el
 *   servidor de Next (una sola IP), así que con el límite real la propia suite se frenaría; el límite lo prueban las pruebas
 *   de PHP.
 * - `LOG_CHANNEL=stderr`: la bitácora va a `.e2e/logs/api.log` y no se mezcla con la de desarrollo.
 * - La cola sigue en `database` (como en producción) sin un worker: los correos y avisos quedan encolados en la base de E2E.
 */
export function apiEnv(): NodeJS.ProcessEnv {
  return {
    ...process.env,
    APP_ENV: 'local',
    APP_DEBUG: 'true',
    APP_URL: E2E.apiUrl,
    // La URL pública del sitio, la misma `APP_URL` del front: con ella arma la API las canónicas y los enlaces.
    FRONTEND_URL: E2E.appUrl,
    DB_DATABASE: E2E.database,
    CACHE_STORE: 'array',
    LOG_CHANNEL: 'stderr',
    QUEUE_CONNECTION: 'database',
    MAIL_MAILER: 'outbox',
    PAYMENTS_DRIVER: 'simulated',
    DEV_TOOLS: 'true',
    AUTH_REQUIRE_EMAIL_VERIFICATION: 'false',
  };
}

/** Entorno del front de E2E: los secretos (`REVALIDATE_SECRET`, `INTERNAL_API_KEY`) los lee Next de `.env.local`. */
function frontEnv(): NodeJS.ProcessEnv {
  const env: NodeJS.ProcessEnv = {
    ...process.env,
    NODE_ENV: 'production',
    API_URL: E2E.apiUrl,
    APP_URL: E2E.appUrl,
    NEXT_TELEMETRY_DISABLED: '1',
  };
  delete env['PORT'];
  return env;
}

function log(message: string): void {
  console.log(`[e2e] ${message}`);
}

async function isListening(port: number): Promise<boolean> {
  const tryHost = (host: string) =>
    new Promise<boolean>((resolve) => {
      const socket = net.connect({ host, port });
      socket.setTimeout(1000);
      socket.once('connect', () => {
        socket.destroy();
        resolve(true);
      });
      socket.once('timeout', () => {
        socket.destroy();
        resolve(false);
      });
      socket.once('error', () => resolve(false));
    });
  return (await tryHost('127.0.0.1')) || (await tryHost('::1'));
}

async function waitForOk(url: string, timeoutMs: number, child?: ChildProcess): Promise<void> {
  const deadline = Date.now() + timeoutMs;
  let last = '';
  while (Date.now() < deadline) {
    if (child && child.exitCode !== null) {
      throw new Error(`El proceso terminó (código ${child.exitCode}) antes de responder en ${url}`);
    }
    try {
      const response = await fetch(url, { headers: { Accept: 'application/json' } });
      if (response.ok) return;
      last = `HTTP ${response.status}`;
    } catch (error) {
      last = error instanceof Error ? error.message : String(error);
    }
    await new Promise((resolve) => setTimeout(resolve, 500));
  }
  throw new Error(`${url} no respondió a tiempo (${last})`);
}

function logStream(name: string) {
  mkdirSync(LOG_DIR, { recursive: true });
  return createWriteStream(path.join(LOG_DIR, `${name}.log`), { flags: 'w' });
}

function tail(file: string, lines = 40): string {
  if (!existsSync(file)) return '';
  return readFileSync(file, 'utf8').split(/\r?\n/).slice(-lines).join('\n');
}

function artisan(args: readonly string[]): string {
  const result = spawnSync('php', ['artisan', ...args, '--no-ansi', '--no-interaction'], {
    cwd: BACKEND,
    env: apiEnv(),
    encoding: 'utf8',
  });
  const output = `${result.stdout ?? ''}${result.stderr ?? ''}`;
  if (result.status !== 0) {
    throw new Error(`php artisan ${args.join(' ')} falló (${result.status}):\n${output}`);
  }
  return output;
}

/** Último «token» de `config:show` (`database.default ........ mysql`). */
const configValue = (key: string): string =>
  artisan(['config:show', key]).trim().split(/\s+/).pop() ?? '';

/** Rehace la base de E2E desde cero. Se niega si Laravel no apunta a `chefconnect_test_e2e` (p. ej. `config:cache`). */
export function prepareDatabase(): void {
  const connection = configValue('database.default');
  const database = configValue(`database.connections.${connection}.database`);
  if (database !== E2E.database) {
    throw new Error(
      `La API de E2E apuntaría a la base «${database}» y no a «${E2E.database}». ` +
        '¿Hay una configuración en caché (backend/bootstrap/cache/config.php)? No se tocó ninguna base.',
    );
  }
  log(`rehaciendo la base ${E2E.database}…`);
  artisan(['migrate:fresh', '--seed', '--force']);
  artisan(['db:seed', '--class=DemoDataSeeder', '--force']);
}

function startApi(): ChildProcess {
  const out = logStream('api');
  const child = spawn(
    'php',
    [
      '-d',
      'zend_extension=opcache',
      '-d',
      'opcache.enable=1',
      '-d',
      'opcache.enable_cli=1',
      '-S',
      `127.0.0.1:${E2E.apiPort}`,
      '-t',
      'backend/public',
      'backend/server-dev.php',
    ],
    { cwd: ROOT, env: apiEnv(), stdio: ['ignore', 'pipe', 'pipe'], windowsHide: true },
  );
  child.stdout?.pipe(out);
  child.stderr?.pipe(out);
  return child;
}

async function buildFront(): Promise<void> {
  const file = path.join(LOG_DIR, 'build.log');
  const out = logStream('build');
  log('compilando el front (next build; la bitácora queda en .e2e/logs/build.log)…');
  const started = Date.now();
  const child = spawn(process.execPath, [NEXT_BIN, 'build'], {
    cwd: ROOT,
    env: frontEnv(),
    stdio: ['ignore', 'pipe', 'pipe'],
    windowsHide: true,
  });
  child.stdout.pipe(out);
  child.stderr.pipe(out);
  const code = await new Promise<number | null>((resolve) => child.once('exit', resolve));
  await new Promise((resolve) => out.end(resolve));
  if (code !== 0) throw new Error(`next build falló (${code}):\n${tail(file)}`);
  log(`front compilado en ${Math.round((Date.now() - started) / 1000)} s`);
}

/**
 * Borra la caché de datos de Next (`unstable_cache`/`fetch`): sus llaves no incluyen la URL de la API, así que una página
 * del CMS guardada en otra corrida (u otra base) se serviría tal cual.
 */
function clearDataCache(): void {
  rmSync(path.join(DIST_DIR, 'cache', 'fetch-cache'), { recursive: true, force: true });
}

function startFront(): ChildProcess {
  const out = logStream('front');
  const child = spawn(process.execPath, [NEXT_BIN, 'start', '-p', String(E2E.frontPort)], {
    cwd: ROOT,
    env: frontEnv(),
    stdio: ['ignore', 'pipe', 'pipe'],
    windowsHide: true,
  });
  child.stdout?.pipe(out);
  child.stderr?.pipe(out);
  return child;
}

async function kill(child: ChildProcess | null): Promise<void> {
  if (!child || child.exitCode !== null || child.pid === undefined) return;
  const exited = new Promise((resolve) => child.once('exit', resolve));
  if (process.platform === 'win32') {
    spawnSync('taskkill', ['/pid', String(child.pid), '/T', '/F'], { windowsHide: true });
  } else {
    child.kill('SIGTERM');
  }
  await Promise.race([exited, new Promise((resolve) => setTimeout(resolve, 5000))]);
}

export interface Stack {
  stop(): Promise<void>;
}

export async function startStack(): Promise<Stack> {
  const [apiUp, frontUp] = await Promise.all([
    isListening(E2E.apiPort),
    isListening(E2E.frontPort),
  ]);
  if (process.env['E2E_REUSE'] === '1' && apiUp && frontUp) {
    log('E2E_REUSE=1: uso la API y el front que ya están encendidos (sin rehacer la base).');
    return { stop: async () => undefined };
  }
  if (apiUp || frontUp) {
    throw new Error(
      `El puerto ${apiUp ? E2E.apiPort : E2E.frontPort} está ocupado. ¿Quedó encendido un servidor de una corrida ` +
        'anterior? Apágalo (o usa E2E_REUSE=1 para reutilizarlo sin rehacer los datos).',
    );
  }

  let api: ChildProcess | null = null;
  let front: ChildProcess | null = null;
  const stop = async () => {
    await kill(front);
    await kill(api);
    clearDataCache();
  };
  // Si el proceso de pruebas muere sin pasar por el cierre, no deja servidores huérfanos.
  const onExit = () => {
    for (const child of [front, api]) {
      if (child?.pid !== undefined && child.exitCode === null) {
        if (process.platform === 'win32') {
          spawnSync('taskkill', ['/pid', String(child.pid), '/T', '/F'], { windowsHide: true });
        } else {
          child.kill('SIGKILL');
        }
      }
    }
  };
  process.once('exit', onExit);

  try {
    const started = Date.now();
    prepareDatabase();
    api = startApi();
    await waitForOk(`${E2E.apiUrl}/api/v1/health`, 60_000, api);
    await seedContent();
    log(`API de E2E lista en ${E2E.apiUrl} (${Math.round((Date.now() - started) / 1000)} s)`);

    const hasBuild = existsSync(path.join(DIST_DIR, 'BUILD_ID'));
    if (process.env['E2E_SKIP_BUILD'] === '1' && hasBuild) {
      log('E2E_SKIP_BUILD=1: reutilizo la compilación de .next.');
    } else {
      await buildFront();
    }
    clearDataCache();
    front = startFront();
    await waitForOk(`${E2E.baseUrl}/api/health`, 90_000, front);
    log(`front de E2E listo en ${E2E.baseUrl}`);
  } catch (error) {
    await stop();
    throw new Error(
      `${error instanceof Error ? error.message : String(error)}\n` +
        `--- api.log ---\n${tail(path.join(LOG_DIR, 'api.log'))}\n` +
        `--- front.log ---\n${tail(path.join(LOG_DIR, 'front.log'))}`,
    );
  }

  return {
    stop: async () => {
      process.removeListener('exit', onExit);
      await stop();
      log('API y front de E2E apagados.');
    },
  };
}
