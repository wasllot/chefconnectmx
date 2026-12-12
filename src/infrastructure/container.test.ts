import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { DEFAULT_BUSINESS_RULES } from '@/domain/rules/business-rules';
import { FakeApi, okData } from '../../tests/support/fake-api';

// `server-only` falla a propósito fuera de Next; aquí solo importa la lógica de selección.
vi.mock('server-only', () => ({}));

type Globals = {
  __chefconnectConfig?: unknown;
  __chefconnectApiContainer?: unknown;
};
const reset = () => {
  const g = globalThis as Globals;
  g.__chefconnectConfig = undefined;
  g.__chefconnectApiContainer = undefined;
};

beforeEach(reset);
afterEach(() => {
  reset();
  vi.unstubAllEnvs();
  vi.unstubAllGlobals();
});

describe('getContainer', () => {
  it('arma el contenedor HTTP con las reglas de GET /meta y lo reutiliza', async () => {
    const api = new FakeApi().on(
      'GET /meta',
      okData({
        rules: { ...DEFAULT_BUSINESS_RULES, commissionBps: 1234 },
        mediaBaseUrl: 'http://m.test/x',
      }),
    );
    vi.stubGlobal('fetch', api.fetch);
    vi.stubEnv('API_URL', 'http://api.test');

    const { getContainer } = await import('./container');
    const container = await getContainer();

    expect(container.config.apiUrl).toBe('http://api.test');
    expect(container.rules.commissionBps).toBe(1234);
    expect(container.mediaBaseUrl).toBe('http://m.test/x');
    // La segunda llamada reutiliza el mismo contenedor (y /meta en memoria).
    expect(await getContainer()).toBe(container);
    expect(api.callsTo('GET /meta')).toHaveLength(1);
  });

  it('una configuración inválida rechaza la promesa en vez de dejar un contenedor a medias', async () => {
    vi.stubEnv('API_URL', 'localhost:8000');
    const { getContainer } = await import('./container');
    await expect(getContainer()).rejects.toThrow(/API_URL/);
    expect((globalThis as Globals).__chefconnectApiContainer).toBeUndefined();
  });

  it('sin API_URL falla con un mensaje que dice qué falta', async () => {
    vi.stubEnv('API_URL', '');
    const { getContainer } = await import('./container');
    await expect(getContainer()).rejects.toThrow(/API_URL: es obligatoria/);
  });
});
