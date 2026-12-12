import { describe, expect, it } from 'vitest';
import { loadConfig } from './env';

const API = { API_URL: 'http://127.0.0.1:8000' };
const cmsSecrets = { REVALIDATE_SECRET: 'r'.repeat(32), INTERNAL_API_KEY: 'k'.repeat(32) };
const PRODUCTION = {
  NODE_ENV: 'production',
  APP_URL: 'https://app.chefconnectmx.com',
  API_URL: 'https://api.chefconnectmx.com',
  ...cmsSecrets,
};

describe('configuración de entorno', () => {
  it('en desarrollo basta con API_URL; lo demás tiene valores por omisión', () => {
    const config = loadConfig(API);
    expect(config.isProduction).toBe(false);
    expect(config.apiUrl).toBe('http://127.0.0.1:8000');
    expect(config.env.APP_URL).toBe('http://localhost:3000');
    expect(config.env.TERMS_VERSION).toMatch(/^terms-/);
  });

  it('sin API_URL se niega a arrancar y dice qué falta', () => {
    expect(() => loadConfig({})).toThrow(/API_URL: es obligatoria/);
    expect(() => loadConfig({ API_URL: '' })).toThrow(/API_URL: es obligatoria/);
  });

  it('API_URL va sin barra final y exige http o https', () => {
    expect(loadConfig({ API_URL: 'http://localhost:8000/' }).apiUrl).toBe('http://localhost:8000');
    expect(loadConfig({ API_URL: 'https://api.chefconnectmx.com//' }).apiUrl).toBe(
      'https://api.chefconnectmx.com',
    );
    expect(() => loadConfig({ API_URL: 'localhost:8000' })).toThrow(/API_URL: debe ser una URL/);
  });

  it('las variables vacías cuentan como no definidas', () => {
    const config = loadConfig({ ...API, WHATSAPP_NUMBER: '', GA_MEASUREMENT_ID: '' });
    expect(config.env.WHATSAPP_NUMBER).toBeUndefined();
    expect(config.env.GA_MEASUREMENT_ID).toBeUndefined();
  });

  it('valida el WhatsApp', () => {
    expect(loadConfig({ ...API, WHATSAPP_NUMBER: '523221234567' }).env.WHATSAPP_NUMBER).toBe(
      '523221234567',
    );
    expect(() => loadConfig({ ...API, WHATSAPP_NUMBER: '+52 322' })).toThrow();
  });

  it('el mensaje de error nombra las variables inválidas', () => {
    expect(() => loadConfig({ ...API, APP_URL: 'no-es-url' })).toThrow(/APP_URL/);
  });

  describe('producción', () => {
    it('arranca con la API y los secretos compartidos del CMS', () => {
      const config = loadConfig(PRODUCTION);
      expect(config.isProduction).toBe(true);
      expect(config.apiUrl).toBe('https://api.chefconnectmx.com');
    });

    it('exige los secretos compartidos del CMS (revalidación y clave de servicio)', () => {
      const { REVALIDATE_SECRET: _r, INTERNAL_API_KEY: _k, ...base } = PRODUCTION;
      expect(() => loadConfig(base)).toThrow(/REVALIDATE_SECRET[\s\S]*INTERNAL_API_KEY/);
    });

    it('la API debe ir por https (salvo hacia la propia máquina) y APP_URL también exige https', () => {
      expect(() => loadConfig({ ...PRODUCTION, API_URL: 'http://api.chefconnectmx.com' })).toThrow(
        /API_URL/,
      );
      expect(() => loadConfig({ ...PRODUCTION, API_URL: 'http://127.0.0.1:8000' })).not.toThrow();
      expect(() => loadConfig({ ...PRODUCTION, APP_URL: 'http://x.com' })).toThrow(/https/);
    });
  });
});
