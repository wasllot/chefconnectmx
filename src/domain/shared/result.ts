import { DomainError } from './errors';

export type Ok<T> = { readonly ok: true; readonly value: T };
export type Err<E> = { readonly ok: false; readonly error: E };

/** Resultado explícito de una operación que puede fallar por reglas de negocio. */
export type Result<T, E = DomainError> = Ok<T> | Err<E>;

export const ok = <T>(value: T): Ok<T> => ({ ok: true, value });
export const err = <E>(error: E): Err<E> => ({ ok: false, error });

export const fail = (
  code: ConstructorParameters<typeof DomainError>[0],
  message?: string,
  details?: Record<string, unknown>,
): Err<DomainError> => err(new DomainError(code, message, details));

/** Devuelve el valor o lanza el error. Solo para tests y código donde el fallo es un bug. */
export function unwrap<T, E>(result: Result<T, E>): T {
  if (result.ok) return result.value;
  throw result.error instanceof Error ? result.error : new Error(String(result.error));
}

export function mapResult<T, U, E>(result: Result<T, E>, fn: (value: T) => U): Result<U, E> {
  return result.ok ? ok(fn(result.value)) : result;
}
