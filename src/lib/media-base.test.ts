import { afterEach, describe, expect, it, vi } from 'vitest';
import { mediaUrl } from '@/web/site';
import { apiMediaBaseUrl, setMediaBaseUrl } from './media-base';

afterEach(() => {
  vi.unstubAllEnvs();
  delete (globalThis as { __chefconnectMediaBase?: string }).__chefconnectMediaBase;
});

describe('base de las fotos públicas', () => {
  it('usa, en este orden: lo que informó la API, la variable pública y {API_URL}/storage/ally-media', () => {
    vi.stubEnv('API_URL', 'http://localhost:8000/');
    vi.stubEnv('NEXT_PUBLIC_MEDIA_BASE_URL', '');
    expect(apiMediaBaseUrl()).toBe('http://localhost:8000/storage/ally-media');
    expect(mediaUrl('x.jpg')).toBe('http://localhost:8000/storage/ally-media/x.jpg');

    vi.stubEnv('NEXT_PUBLIC_MEDIA_BASE_URL', 'https://cdn.test/media/');
    expect(apiMediaBaseUrl()).toBe('https://cdn.test/media');

    setMediaBaseUrl('https://api.test/storage/ally-media/');
    expect(apiMediaBaseUrl()).toBe('https://api.test/storage/ally-media');
    expect(mediaUrl('demo/a/foto.jpg')).toBe('https://api.test/storage/ally-media/demo/a/foto.jpg');
  });

  it('sin foto, o sin API_URL (fuera del servidor), no hay URL', () => {
    vi.stubEnv('API_URL', 'http://localhost:8000');
    expect(mediaUrl(null)).toBeNull();
    vi.stubEnv('API_URL', '');
    expect(apiMediaBaseUrl()).toBeNull();
    expect(mediaUrl('x.jpg')).toBeNull();
  });
});
