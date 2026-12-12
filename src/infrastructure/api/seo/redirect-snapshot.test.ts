import { describe, expect, it } from 'vitest';
import { RedirectSnapshotSource } from './redirect-snapshot';

const snapshot = (version: string, rules: unknown[]) =>
  new Response(JSON.stringify({ data: { version, rules } }), {
    status: 200,
    headers: { 'Content-Type': 'application/json', ETag: `"${version}"` },
  });

const rule = { m: 'exact', s: '/es/nosotros-viejo', t: '/es/how-it-works', c: 301, q: true };

/** `fetch` falso programable: cada llamada toma la siguiente respuesta (o promesa) de la lista. */
function fakeFetch(...responses: Array<Response | Error | Promise<Response>>) {
  const calls: { url: string; headers: Headers }[] = [];
  const impl = (async (input: RequestInfo | URL, init?: RequestInit) => {
    calls.push({ url: String(input), headers: new Headers(init?.headers) });
    const next = responses.shift();
    if (!next) throw new Error('sin respuesta');
    if (next instanceof Error) throw next;
    return next;
  }) as typeof fetch;
  return { impl, calls };
}

describe('RedirectSnapshotSource', () => {
  it('pide la instantánea y la conserva mientras está fresca', async () => {
    let now = 0;
    const api = fakeFetch(snapshot('v1', [rule]));
    const source = new RedirectSnapshotSource({
      apiUrl: 'http://api.test/api/v1/',
      fetch: api.impl,
      now: () => now,
    });
    const first = await source.current();
    expect(first?.match('/es/nosotros-viejo')?.target).toBe('/es/how-it-works');
    expect(api.calls[0]!.url).toBe('http://api.test/api/v1/cms/redirects/snapshot');
    now += 10_000;
    expect(await source.current()).toBe(first);
    expect(api.calls).toHaveLength(1);
  });

  it('al vencer pregunta con If-None-Match y un 304 conserva las reglas', async () => {
    let now = 0;
    const api = fakeFetch(snapshot('v1', [rule]), new Response(null, { status: 304 }));
    const source = new RedirectSnapshotSource({
      apiUrl: 'http://api.test',
      fetch: api.impl,
      now: () => now,
    });
    const first = await source.current();
    now += 60_000;
    const second = await source.current();
    expect(api.calls[1]!.headers.get('If-None-Match')).toBe('"v1"');
    expect(second).toBe(first);
    expect(source.currentVersion).toBe('v1');
  });

  it('una versión nueva reemplaza las reglas', async () => {
    let now = 0;
    const api = fakeFetch(snapshot('v1', [rule]), snapshot('v2', []));
    const source = new RedirectSnapshotSource({
      apiUrl: 'http://api.test',
      fetch: api.impl,
      now: () => now,
    });
    await source.current();
    now += 60_000;
    const matcher = await source.current();
    expect(matcher?.match('/es/nosotros-viejo')).toBeNull();
    expect(source.currentVersion).toBe('v2');
  });

  it('ante un error conserva la última instantánea buena y reintenta a los 10 s', async () => {
    let now = 0;
    const api = fakeFetch(snapshot('v1', [rule]), new Error('ECONNREFUSED'), snapshot('v2', []));
    const source = new RedirectSnapshotSource({
      apiUrl: 'http://api.test',
      fetch: api.impl,
      now: () => now,
    });
    await source.current();
    now += 60_000;
    const afterError = await source.current();
    expect(afterError?.match('/es/nosotros-viejo')).not.toBeNull();
    now += 5_000;
    await source.current();
    expect(api.calls).toHaveLength(2); // aún no reintenta
    now += 6_000;
    await source.current();
    expect(api.calls).toHaveLength(3);
    expect(source.currentVersion).toBe('v2');
  });

  it('una respuesta fuera de contrato o un 500 no borran las reglas', async () => {
    let now = 0;
    const api = fakeFetch(
      snapshot('v1', [rule]),
      new Response(JSON.stringify({ data: { version: 1 } }), { status: 200 }),
      new Response('error', { status: 500 }),
    );
    const source = new RedirectSnapshotSource({
      apiUrl: 'http://api.test',
      fetch: api.impl,
      now: () => now,
    });
    await source.current();
    now += 60_000;
    expect((await source.current())?.size).toBe(1);
    now += 60_000;
    expect((await source.current())?.size).toBe(1);
  });

  it('sin API desde el arranque no hay redirecciones (y no lanza)', async () => {
    const api = fakeFetch(new Error('caída'));
    const source = new RedirectSnapshotSource({ apiUrl: 'http://api.test', fetch: api.impl });
    expect(await source.current()).toBeNull();
  });

  it('no espera más del límite: si la API tarda, responde con lo que tiene', async () => {
    let now = 0;
    let release: (response: Response) => void = () => {};
    const slow = new Promise<Response>((resolve) => {
      release = resolve;
    });
    const api = fakeFetch(snapshot('v1', [rule]), slow);
    const source = new RedirectSnapshotSource({
      apiUrl: 'http://api.test',
      fetch: api.impl,
      now: () => now,
      maxWaitMs: 20,
    });
    await source.current();
    now += 60_000;
    const started = performance.now();
    const matcher = await source.current();
    expect(performance.now() - started).toBeLessThan(250);
    expect(matcher?.size).toBe(1);
    expect(source.currentVersion).toBe('v1');
    release(snapshot('v2', []));
    await new Promise((resolve) => setTimeout(resolve, 10));
    expect(source.currentVersion).toBe('v2');
  });
});
