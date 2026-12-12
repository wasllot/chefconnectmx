import type { Result } from '@/domain/shared/result';
import type { Locale, UserId } from '@/domain/shared/types';
import type { UserRole } from '../actor';

/** Persona con sesión iniciada, con sus datos de negocio (`GET /auth/me`). */
export interface SessionUser {
  readonly id: UserId;
  readonly role: UserRole;
  readonly fullName: string;
  readonly email: string;
  readonly phone: string;
  readonly locale: Locale;
}

export interface SignUpInput {
  readonly fullName: string;
  readonly email: string;
  readonly phone: string;
  readonly password: string;
  readonly locale: Locale;
  readonly termsVersion: string;
  readonly privacyVersion: string;
}

/**
 * Cuentas y sesión. Es un servicio ligado a la petición actual (lee y escribe las cookies de sesión),
 * por eso se crea por petición. Lo implementa la API de Laravel (token de Sanctum en una cookie httpOnly).
 */
export interface IdentityProvider {
  signUp(input: SignUpInput): Promise<Result<{ readonly needsEmailVerification: boolean }>>;
  signIn(input: {
    readonly email: string;
    readonly password: string;
  }): Promise<Result<SessionUser>>;
  signOut(): Promise<void>;
  /** Envía el enlace para restablecer la contraseña. Nunca revela si el correo tiene cuenta. */
  requestPasswordReset(input: { readonly email: string; readonly locale: Locale }): Promise<void>;
  /** Canjea el código de un enlace del correo (verificación de cuenta o recuperación) y abre la sesión. */
  completeEmailLink(code: string): Promise<Result<void>>;
  /** Cambia la contraseña de la persona con sesión (p. ej. tras abrir el enlace de recuperación). */
  updatePassword(newPassword: string): Promise<Result<void>>;
  currentUser(): Promise<SessionUser | null>;
}
