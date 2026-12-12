import { describe, expect, it } from 'vitest';
import { forwardDownload } from './proxy-download';

describe('forwardDownload', () => {
  it('reenvía el cuerpo y solo Content-Type y Content-Disposition, sin caché', async () => {
    const upstream = new Response('folio,monto\n', {
      headers: {
        'Content-Type': 'text/csv; charset=utf-8',
        'Content-Disposition': 'attachment; filename="liquidaciones-due-2027-01-10.csv"',
        'Set-Cookie': 'x=1',
        'X-Interno': 'secreto',
      },
    });
    const response = forwardDownload(upstream);

    expect(response.status).toBe(200);
    expect(response.headers.get('Content-Type')).toBe('text/csv; charset=utf-8');
    expect(response.headers.get('Content-Disposition')).toContain('liquidaciones-due');
    expect(response.headers.get('Cache-Control')).toBe('no-store');
    expect(response.headers.has('Set-Cookie')).toBe(false);
    expect(response.headers.has('X-Interno')).toBe(false);
    expect(await response.text()).toBe('folio,monto\n');
  });

  it('un rechazo de la API (no existe, sin permiso, sin sesión) es 404 para quien descarga', () => {
    for (const status of [401, 403, 404, 422]) {
      expect(forwardDownload(new Response(null, { status })).status).toBe(404);
    }
  });

  it('una falla de la API es 502', () => {
    expect(forwardDownload(new Response(null, { status: 500 })).status).toBe(502);
    expect(forwardDownload(new Response(null, { status: 503 })).status).toBe(502);
  });
});
