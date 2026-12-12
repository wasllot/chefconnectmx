import { describe, expect, it } from 'vitest';
import { canOptimizeRemoteImage } from './remote-images';

const host = 'api.chefconnectmx.com';

describe('fotos remotas que puede optimizar next/image', () => {
  it('optimiza las de /storage/ del host de la API configurado', () => {
    expect(
      canOptimizeRemoteImage('https://api.chefconnectmx.com/storage/ally-media/a/foto.jpg', host),
    ).toBe(true);
  });

  it('no optimiza otro host, otra ruta ni una dirección local', () => {
    expect(canOptimizeRemoteImage('https://cdn.otro.com/storage/foto.jpg', host)).toBe(false);
    expect(canOptimizeRemoteImage('https://api.chefconnectmx.com/otra/foto.jpg', host)).toBe(false);
    expect(canOptimizeRemoteImage('http://localhost:8000/storage/foto.jpg', 'localhost:8000')).toBe(
      false,
    );
    expect(canOptimizeRemoteImage('http://127.0.0.1:8000/storage/foto.jpg', '127.0.0.1:8000')).toBe(
      false,
    );
  });

  it('sin host configurado al compilar, o con una URL inválida, no optimiza', () => {
    expect(canOptimizeRemoteImage('https://api.chefconnectmx.com/storage/foto.jpg', '')).toBe(
      false,
    );
    expect(canOptimizeRemoteImage('no es una url', host)).toBe(false);
  });
});
