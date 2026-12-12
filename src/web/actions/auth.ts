'use server';

import { z } from 'zod';
import type { ErrorCode } from '@/domain/shared/errors';
import type { Locale } from '@/domain/shared/types';
import { redirect } from '@/i18n/navigation';
import { getContainer } from '@/infrastructure/container';
import { getIdentity, homeForRole } from '../session';

export type AuthFormState =
  { readonly errorCode?: ErrorCode; readonly verifyEmail?: boolean } | undefined;

/** Solo rutas internas ("/bookings"); evita que `next` sirva para redirigir a otro sitio. */
function safeNextPath(value: FormDataEntryValue | null): string {
  const path = typeof value === 'string' ? value : '';
  return /^\/(?!\/)[\w\-/?=&.%]*$/.test(path) && !path.includes('..') ? path : '/bookings';
}

const loginSchema = z.object({
  email: z.string().trim().min(3).max(254),
  password: z.string().min(1).max(200),
});

export async function loginAction(
  locale: Locale,
  _previous: AuthFormState,
  formData: FormData,
): Promise<AuthFormState> {
  const parsed = loginSchema.safeParse(Object.fromEntries(formData));
  if (!parsed.success) return { errorCode: 'validation_failed' };

  const identity = await getIdentity();
  const result = await identity.signIn(parsed.data);
  if (!result.ok) return { errorCode: result.error.code };

  redirect({
    href: formData.get('next')
      ? safeNextPath(formData.get('next'))
      : homeForRole(result.value.role),
    locale,
  });
}

const registerSchema = z.object({
  fullName: z.string().trim().min(2).max(120),
  email: z.email().max(254),
  phone: z.string().trim().min(7).max(25),
  password: z.string().min(1).max(200),
});

export async function registerAction(
  locale: Locale,
  _previous: AuthFormState,
  formData: FormData,
): Promise<AuthFormState> {
  const parsed = registerSchema.safeParse(Object.fromEntries(formData));
  if (!parsed.success) return { errorCode: 'validation_failed' };
  if (formData.get('terms') !== 'on') return { errorCode: 'terms_not_accepted' };

  const { config } = await getContainer();
  const identity = await getIdentity();
  const result = await identity.signUp({
    ...parsed.data,
    email: parsed.data.email.toLowerCase(),
    locale,
    termsVersion: config.env.TERMS_VERSION,
    privacyVersion: config.env.PRIVACY_VERSION,
  });
  if (!result.ok) return { errorCode: result.error.code };
  if (result.value.needsEmailVerification) return { verifyEmail: true };

  redirect({ href: safeNextPath(formData.get('next')), locale });
}

export async function logoutAction(locale: Locale): Promise<void> {
  const identity = await getIdentity();
  await identity.signOut();
  redirect({ href: '/', locale });
}
