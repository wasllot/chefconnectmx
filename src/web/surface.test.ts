import { describe, expect, it } from 'vitest';
import { isPanelPath, surfaceOf } from './surface';

describe('superficie de una ruta (panel o sitio público)', () => {
  it('los paneles de administración y del aliado, con o sin idioma', () => {
    for (const path of [
      '/es/admin',
      '/en/admin/bookings',
      '/admin/seo/entities',
      '/es/ally',
      '/en/ally/today',
      '/ally/packages/new',
    ]) {
      expect(isPanelPath(path)).toBe(true);
    }
  });

  it('la solicitud de alta del aliado y el resto del sitio son públicos', () => {
    for (const path of [
      '/',
      '/es',
      '/es/ally/apply',
      '/ally/apply/',
      '/es/allies',
      '/es/chef/admin',
      '/es/administracion',
      '/es/allyx',
    ]) {
      expect(isPanelPath(path)).toBe(false);
    }
  });

  it('no distingue mayúsculas y da el nombre de la superficie', () => {
    expect(surfaceOf('/ES/Admin')).toBe('panel');
    expect(surfaceOf('/es/faq')).toBe('site');
  });
});
