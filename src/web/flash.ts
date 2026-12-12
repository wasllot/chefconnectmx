import type { ErrorCode } from '@/domain/shared/errors';
import type { Result } from '@/domain/shared/result';
import type { Locale } from '@/domain/shared/types';
import { redirect } from '@/i18n/navigation';

type Query = Record<string, string>;

/**
 * Termina una acción redirigiendo a la misma pantalla con un mensaje: `?ok=<clave>` si salió bien o
 * `?error=<código>` si el caso de uso devolvió un error de negocio. Solo viajan claves cortas y códigos conocidos;
 * el texto lo decide la pantalla (nunca se muestra contenido de la URL).
 */
export function backWith(
  locale: Locale,
  pathname: string,
  result: Result<unknown> | { readonly ok: true },
  okKey = 'saved',
  extra: Query = {},
): never {
  const query: Query = result.ok
    ? { ok: okKey, ...extra }
    : { error: result.error.code satisfies ErrorCode as string, ...extra };
  redirect({ href: { pathname, query }, locale });
}

/** Termina una acción con un error de validación (o cualquier código de negocio) en la misma pantalla. */
export function failWith(
  locale: Locale,
  pathname: string,
  code: ErrorCode,
  extra: Query = {},
): never {
  redirect({ href: { pathname, query: { error: code, ...extra } }, locale });
}

/** Lee un campo de texto de un formulario (cadena vacía si no vino o no es texto). */
export const field = (formData: FormData, name: string): string => {
  const value = formData.get(name);
  return typeof value === 'string' ? value : '';
};

export const fields = (formData: FormData, name: string): string[] =>
  formData.getAll(name).filter((v): v is string => typeof v === 'string');

/** Número entero de un campo (NaN si no es un número válido). */
export const intField = (formData: FormData, name: string): number => {
  const raw = field(formData, name).trim();
  return raw === '' ? Number.NaN : Number(raw);
};

/** Lee un archivo subido y lo convierte a bytes. `null` si no se eligió ninguno. */
export async function fileField(formData: FormData, name: string) {
  const value = formData.get(name);
  if (!(value instanceof File) || value.size === 0) return null;
  return {
    fileName: value.name,
    contentType: value.type,
    data: new Uint8Array(await value.arrayBuffer()),
  };
}
