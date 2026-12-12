'use server';

import { z } from 'zod';
import type { ErrorCode } from '@/domain/shared/errors';
import type { Locale } from '@/domain/shared/types';
import { getIdentity } from '../session';

export type PasswordFormState =
  { readonly errorCode?: ErrorCode; readonly done?: boolean } | undefined;

const emailSchema = z.object({ email: z.email().max(254) });

/** Pide el enlace de recuperación. Siempre responde igual, exista o no el correo. */
export async function requestPasswordResetAction(
  locale: Locale,
  _previous: PasswordFormState,
  formData: FormData,
): Promise<PasswordFormState> {
  const parsed = emailSchema.safeParse({ email: String(formData.get('email') ?? '').trim() });
  if (!parsed.success) return { errorCode: 'validation_failed' };
  const identity = await getIdentity();
  await identity.requestPasswordReset({ email: parsed.data.email.toLowerCase(), locale });
  return { done: true };
}

export async function updatePasswordAction(
  _locale: Locale,
  _previous: PasswordFormState,
  formData: FormData,
): Promise<PasswordFormState> {
  const password = String(formData.get('password') ?? '');
  if (password.length < 8 || password.length > 200) return { errorCode: 'weak_password' };
  const identity = await getIdentity();
  const result = await identity.updatePassword(password);
  return result.ok ? { done: true } : { errorCode: result.error.code };
}
