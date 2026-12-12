import { describe, expect, it } from 'vitest';
import { clientIpFromHeaders } from './next-client-ip';

const from = (values: Record<string, string>) => (name: string) => values[name] ?? null;

describe('IP del visitante desde las cabeceras del proxy', () => {
  it('prefiere X-Real-IP, que pone el proxy y no el navegador', () => {
    expect(
      clientIpFromHeaders(from({ 'x-real-ip': '203.0.113.7', 'x-forwarded-for': '1.1.1.1' })),
    ).toBe('203.0.113.7');
  });

  it('sin X-Real-IP toma el último salto de X-Forwarded-For (los anteriores los puede inventar el cliente)', () => {
    expect(clientIpFromHeaders(from({ 'x-forwarded-for': '6.6.6.6, 198.51.100.4' }))).toBe(
      '198.51.100.4',
    );
    expect(clientIpFromHeaders(from({ 'x-forwarded-for': '2001:db8::1' }))).toBe('2001:db8::1');
  });

  it('descarta lo que no es una IP y responde null sin cabeceras', () => {
    expect(clientIpFromHeaders(from({ 'x-real-ip': 'no-soy-ip' }))).toBeNull();
    expect(clientIpFromHeaders(from({ 'x-forwarded-for': '1.1.1.1, basura' }))).toBeNull();
    expect(clientIpFromHeaders(from({}))).toBeNull();
  });
});
