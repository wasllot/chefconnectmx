import type { IdentityProvider, SessionUser, SignUpInput } from '@/application/ports/identity';
import type { Logger } from '@/application/ports/system';
import { fail, ok, type Result } from '@/domain/shared/result';
import type { Locale } from '@/domain/shared/types';
import type { CookieJar } from '../auth/cookie-jar';
import { ApiError, mapResult, type ApiClient } from './api-client';

/** Cookie httpOnly con el token de la API: el navegador la guarda pero nunca la lee ni habla con la API. */
export const SESSION_COOKIE = 'cc_session';
/** Igual que la vida del token en la API (7 días). */
export const SESSION_MAX_AGE_SECONDS = 7 * 24 * 60 * 60;

interface SessionDto {
  readonly token: string;
  readonly user: SessionUser;
}

export interface ApiIdentityOptions {
  /** `true` en producción: la cookie solo viaja por https. */
  readonly secure: boolean;
  readonly logger?: Logger;
}

/**
 * Cuentas y sesión sobre la API de Laravel. La sesión es el token de Sanctum guardado en la cookie `cc_session`;
 * este proveedor la abre, la renueva al volver a entrar y la borra al salir. Se crea por petición (lee y escribe
 * las cookies de la petición actual).
 */
export class ApiIdentityProvider implements IdentityProvider {
  constructor(
    private readonly client: ApiClient,
    private readonly cookies: CookieJar,
    private readonly options: ApiIdentityOptions,
  ) {}

  async signUp(input: SignUpInput): Promise<Result<{ readonly needsEmailVerification: boolean }>> {
    // Las versiones de T&C y privacidad las pone la API (config), no el navegador ni este servidor.
    const { fullName, email, phone, password, locale } = input;
    const result = await this.client.request<{
      needsEmailVerification: boolean;
      token: string | null;
      user: SessionUser | null;
    }>('POST', '/auth/register', {
      auth: 'none',
      json: { fullName, email, phone, password, locale },
    });
    if (!result.ok) return result;
    if (result.value.token) this.openSession(result.value.token);
    return ok({ needsEmailVerification: result.value.needsEmailVerification });
  }

  async signIn(input: {
    readonly email: string;
    readonly password: string;
  }): Promise<Result<SessionUser>> {
    const result = await this.client.request<SessionDto>('POST', '/auth/login', {
      auth: 'none',
      json: { email: input.email, password: input.password },
    });
    if (!result.ok) return result;
    this.openSession(result.value.token);
    return ok(result.value.user);
  }

  async signOut(): Promise<void> {
    const token = this.cookies.get(SESSION_COOKIE);
    if (token) {
      // Si la API no responde igual se cierra la sesión aquí: el token vence solo a los 7 días.
      await this.client.request('POST', '/auth/logout', { token }).catch((error: unknown) =>
        this.options.logger?.warn('No se pudo revocar el token al cerrar sesión', {
          error: error instanceof Error ? error.message : String(error),
        }),
      );
    }
    this.cookies.delete(SESSION_COOKIE);
  }

  async requestPasswordReset(input: {
    readonly email: string;
    readonly locale: Locale;
  }): Promise<void> {
    // La API responde igual exista o no la cuenta; un error de negocio tampoco debe revelar nada.
    await this.client.request('POST', '/auth/password/forgot', {
      auth: 'none',
      json: { email: input.email, locale: input.locale },
    });
  }

  async completeEmailLink(code: string): Promise<Result<void>> {
    const result = await this.client.request<SessionDto>('POST', '/auth/email-link/redeem', {
      auth: 'none',
      json: { code },
    });
    if (!result.ok) return result;
    this.openSession(result.value.token);
    return ok(undefined);
  }

  async updatePassword(newPassword: string): Promise<Result<void>> {
    const token = this.cookies.get(SESSION_COOKIE);
    if (!token) return fail('forbidden', 'Inicia sesión para cambiar la contraseña');
    const result = await this.client.request<null>('PUT', '/auth/password', {
      token,
      json: { newPassword },
    });
    return mapResult(result, () => undefined);
  }

  async currentUser(): Promise<SessionUser | null> {
    const token = this.cookies.get(SESSION_COOKIE);
    if (!token) return null;
    try {
      const result = await this.client.request<SessionUser>('GET', '/auth/me', { token });
      // 401 (token vencido o revocado) llega como `forbidden`: no hay sesión.
      return result.ok ? result.value : null;
    } catch (error) {
      if (!(error instanceof ApiError)) throw error;
      // Con la API caída se ve como "sin sesión" en vez de romper hasta la página de error.
      this.options.logger?.warn('No se pudo consultar la sesión', { error: error.message });
      return null;
    }
  }

  private openSession(token: string): void {
    this.cookies.set(SESSION_COOKIE, token, {
      httpOnly: true,
      sameSite: 'lax',
      secure: this.options.secure,
      path: '/',
      maxAge: SESSION_MAX_AGE_SECONDS,
    });
  }
}
