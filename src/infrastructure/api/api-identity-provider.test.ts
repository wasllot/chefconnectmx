import { describe, expect, it } from 'vitest';
import type { SessionUser } from '@/application/ports/identity';
import { errorBody, FakeApi, fakeToken, okData } from '../../../tests/support/fake-api';
import type { CookieJar, CookieOptions } from '../auth/cookie-jar';
import { ApiClient } from './api-client';
import {
  ApiIdentityProvider,
  SESSION_COOKIE,
  SESSION_MAX_AGE_SECONDS,
} from './api-identity-provider';

const USER = {
  id: '00000000-0000-4000-8000-0000000000d1',
  role: 'diner',
  fullName: 'Carla Comensal',
  email: 'carla@example.com',
  phone: '3221234567',
  locale: 'es',
} as unknown as SessionUser;

/** Cookies de una petición, en memoria, anotando cómo se escribieron. */
class MemoryJar implements CookieJar {
  readonly written: Array<{ name: string; value: string; options?: CookieOptions }> = [];
  private readonly store = new Map<string, string>();

  constructor(initial: Record<string, string> = {}) {
    for (const [name, value] of Object.entries(initial)) this.store.set(name, value);
  }
  getAll() {
    return [...this.store].map(([name, value]) => ({ name, value }));
  }
  get(name: string) {
    return this.store.get(name);
  }
  set(name: string, value: string, options?: CookieOptions) {
    this.store.set(name, value);
    this.written.push({ name, value, ...(options ? { options } : {}) });
  }
  delete(name: string) {
    this.store.delete(name);
  }
}

function identity(api: FakeApi, jar: CookieJar, secure = false) {
  // El proveedor de token del cliente no se usa para la identidad: la sesión sale de la cookie de la petición.
  const client = new ApiClient({
    baseUrl: 'http://api.test',
    tokenProvider: fakeToken('token-del-proveedor'),
    fetch: api.fetch,
  });
  return new ApiIdentityProvider(client, jar, { secure });
}

describe('ApiIdentityProvider', () => {
  it('signIn guarda el token en la cookie httpOnly cc_session y devuelve a la persona', async () => {
    const api = new FakeApi().on('POST /auth/login', okData({ token: 'tok-123', user: USER }));
    const jar = new MemoryJar();

    const result = await identity(api, jar, true).signIn({
      email: 'carla@example.com',
      password: 'secreta123',
    });

    expect(result).toEqual({ ok: true, value: USER });
    expect(jar.get(SESSION_COOKIE)).toBe('tok-123');
    expect(jar.written[0]?.options).toEqual({
      httpOnly: true,
      sameSite: 'lax',
      secure: true,
      path: '/',
      maxAge: SESSION_MAX_AGE_SECONDS,
    });
    expect(SESSION_MAX_AGE_SECONDS).toBe(7 * 24 * 60 * 60);
    // El inicio de sesión no manda ninguna credencial previa (ni un token viejo ni el del proveedor).
    expect(api.calls[0]?.headers.has('Authorization')).toBe(false);
    expect(api.calls[0]?.json).toEqual({ email: 'carla@example.com', password: 'secreta123' });
  });

  it('signIn con credenciales malas devuelve el error y no abre sesión', async () => {
    const api = new FakeApi().on('POST /auth/login', errorBody(401, 'invalid_credentials'));
    const jar = new MemoryJar();
    const result = await identity(api, jar).signIn({ email: 'x@y.z', password: 'mala' });
    expect(result.ok).toBe(false);
    if (!result.ok) expect(result.error.code).toBe('invalid_credentials');
    expect(jar.get(SESSION_COOKIE)).toBeUndefined();
  });

  it('signIn con la cuenta sin verificar devuelve email_not_verified', async () => {
    const api = new FakeApi().on('POST /auth/login', errorBody(403, 'email_not_verified'));
    const result = await identity(api, new MemoryJar()).signIn({ email: 'x@y.z', password: 'p' });
    if (result.ok) throw new Error('debía fallar');
    expect(result.error.code).toBe('email_not_verified');
  });

  it('signUp sin verificación abre sesión; no manda las versiones de T&C (las pone la API)', async () => {
    const api = new FakeApi().on(
      'POST /auth/register',
      okData({ needsEmailVerification: false, token: 'tok-nuevo', user: USER }, 201),
    );
    const jar = new MemoryJar();

    const result = await identity(api, jar).signUp({
      fullName: 'Carla',
      email: 'carla@example.com',
      phone: '3221234567',
      password: 'secreta123',
      locale: 'es',
      termsVersion: 'terms-2026-12',
      privacyVersion: 'privacy-2026-12',
    });

    expect(result).toEqual({ ok: true, value: { needsEmailVerification: false } });
    expect(jar.get(SESSION_COOKIE)).toBe('tok-nuevo');
    expect(api.calls[0]?.json).toEqual({
      fullName: 'Carla',
      email: 'carla@example.com',
      phone: '3221234567',
      password: 'secreta123',
      locale: 'es',
    });
  });

  it('signUp que exige verificar el correo no abre sesión', async () => {
    const api = new FakeApi().on(
      'POST /auth/register',
      okData({ needsEmailVerification: true, token: null, user: null }, 201),
    );
    const jar = new MemoryJar();
    const result = await identity(api, jar).signUp({
      fullName: 'Carla',
      email: 'c@example.com',
      phone: '3221234567',
      password: 'secreta123',
      locale: 'es',
      termsVersion: 't',
      privacyVersion: 'p',
    });
    expect(result).toEqual({ ok: true, value: { needsEmailVerification: true } });
    expect(jar.get(SESSION_COOKIE)).toBeUndefined();
  });

  it('signUp con un correo repetido devuelve email_already_registered', async () => {
    const api = new FakeApi().on('POST /auth/register', errorBody(409, 'email_already_registered'));
    const result = await identity(api, new MemoryJar()).signUp({
      fullName: 'Carla',
      email: 'c@example.com',
      phone: '3221234567',
      password: 'secreta123',
      locale: 'es',
      termsVersion: 't',
      privacyVersion: 'p',
    });
    if (result.ok) throw new Error('debía fallar');
    expect(result.error.code).toBe('email_already_registered');
  });

  it('currentUser lee /auth/me con el token de la cookie', async () => {
    const api = new FakeApi().on('GET /auth/me', okData(USER));
    const user = await identity(api, new MemoryJar({ [SESSION_COOKIE]: 'tok-9' })).currentUser();
    expect(user).toEqual(USER);
    expect(api.calls[0]?.headers.get('Authorization')).toBe('Bearer tok-9');
  });

  it('currentUser sin cookie es null y ni siquiera llama a la API', async () => {
    const api = new FakeApi();
    expect(await identity(api, new MemoryJar()).currentUser()).toBeNull();
    expect(api.calls).toHaveLength(0);
  });

  it('currentUser con un token vencido (401) es null y no revienta', async () => {
    const api = new FakeApi().on('GET /auth/me', errorBody(401, 'unauthenticated'));
    expect(
      await identity(api, new MemoryJar({ [SESSION_COOKIE]: 'viejo' })).currentUser(),
    ).toBeNull();
  });

  it('currentUser con la API caída se ve como "sin sesión" (no rompe la página)', async () => {
    const api = new FakeApi(); // sin rutas: falla como una conexión rechazada
    expect(
      await identity(api, new MemoryJar({ [SESSION_COOKIE]: 'tok' })).currentUser(),
    ).toBeNull();
  });

  it('signOut revoca el token y borra la cookie', async () => {
    const api = new FakeApi().on('POST /auth/logout', okData(null));
    const jar = new MemoryJar({ [SESSION_COOKIE]: 'tok-9' });
    await identity(api, jar).signOut();
    expect(api.calls[0]?.headers.get('Authorization')).toBe('Bearer tok-9');
    expect(jar.get(SESSION_COOKIE)).toBeUndefined();
  });

  it('signOut borra la cookie aunque la API no responda', async () => {
    const api = new FakeApi();
    const jar = new MemoryJar({ [SESSION_COOKIE]: 'tok-9' });
    await identity(api, jar).signOut();
    expect(jar.get(SESSION_COOKIE)).toBeUndefined();
  });

  it('completeEmailLink canjea el código y abre la sesión', async () => {
    const api = new FakeApi().on(
      'POST /auth/email-link/redeem',
      okData({ token: 'tok-link', user: USER }),
    );
    const jar = new MemoryJar();
    const result = await identity(api, jar).completeEmailLink('codigo-123');
    expect(result).toEqual({ ok: true, value: undefined });
    expect(jar.get(SESSION_COOKIE)).toBe('tok-link');
    expect(api.calls[0]?.json).toEqual({ code: 'codigo-123' });
  });

  it('completeEmailLink con un código vencido devuelve el error y no abre sesión', async () => {
    const api = new FakeApi().on(
      'POST /auth/email-link/redeem',
      errorBody(401, 'invalid_credentials'),
    );
    const jar = new MemoryJar();
    const result = await identity(api, jar).completeEmailLink('viejo');
    expect(result.ok).toBe(false);
    expect(jar.get(SESSION_COOKIE)).toBeUndefined();
  });

  it('requestPasswordReset responde igual aunque la API diga que no hay cuenta', async () => {
    const api = new FakeApi().on('POST /auth/password/forgot', errorBody(422, 'validation_failed'));
    await expect(
      identity(api, new MemoryJar()).requestPasswordReset({ email: 'x@y.z', locale: 'es' }),
    ).resolves.toBeUndefined();
    expect(api.calls[0]?.json).toEqual({ email: 'x@y.z', locale: 'es' });
  });

  it('updatePassword usa el token de la sesión y exige tener sesión', async () => {
    const api = new FakeApi().on('PUT /auth/password', okData(null));
    const withSession = await identity(
      api,
      new MemoryJar({ [SESSION_COOKIE]: 'tok-9' }),
    ).updatePassword('nueva-clave-1');
    expect(withSession.ok).toBe(true);
    expect(api.calls[0]?.headers.get('Authorization')).toBe('Bearer tok-9');
    expect(api.calls[0]?.json).toEqual({ newPassword: 'nueva-clave-1' });

    const without = await identity(api, new MemoryJar()).updatePassword('nueva-clave-1');
    expect(without.ok).toBe(false);
    if (!without.ok) expect(without.error.code).toBe('forbidden');
    expect(api.calls).toHaveLength(1);
  });

  it('updatePassword con una clave débil devuelve weak_password', async () => {
    const api = new FakeApi().on('PUT /auth/password', errorBody(422, 'weak_password'));
    const result = await identity(api, new MemoryJar({ [SESSION_COOKIE]: 'tok-9' })).updatePassword(
      'corta',
    );
    if (result.ok) throw new Error('debía fallar');
    expect(result.error.code).toBe('weak_password');
  });
});
