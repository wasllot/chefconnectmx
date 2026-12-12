'use client';

import { useLocale, useTranslations } from 'next-intl';
import { useActionState } from 'react';
import { keepFieldsOnSubmit } from '@/components/keep-fields-on-submit';
import type { Locale } from '@/domain/shared/types';
import { Link } from '@/i18n/navigation';
import { requestPasswordResetAction, updatePasswordAction } from '@/web/actions/password';
import { Alert } from './alert';
import { ui } from './ui';

export function ForgotPasswordForm() {
  const t = useTranslations('auth.forgot');
  const errors = useTranslations('errors');
  const locale = useLocale() as Locale;
  const [state, action, pending] = useActionState(
    requestPasswordResetAction.bind(null, locale),
    undefined,
  );

  return (
    <form action={action} onSubmit={keepFieldsOnSubmit(action)} className={`${ui.card} space-y-4`}>
      <h1 className="text-2xl font-bold">{t('title')}</h1>
      <p className="text-sm text-muted">{t('text')}</p>
      {state?.errorCode && <Alert tone="error">{errors(state.errorCode)}</Alert>}
      {state?.done && <Alert tone="success">{t('sent')}</Alert>}
      <div>
        <label htmlFor="email" className={ui.label}>
          {t('email')}
        </label>
        <input
          id="email"
          name="email"
          type="email"
          autoComplete="email"
          required
          className={ui.input}
        />
      </div>
      <button type="submit" disabled={pending} className={`${ui.buttonPrimary} w-full`}>
        {t('submit')}
      </button>
      <p className="text-center text-sm">
        <Link href="/login" className="font-semibold text-brand-800 hover:underline">
          {t('back')}
        </Link>
      </p>
    </form>
  );
}

export function ResetPasswordForm() {
  const t = useTranslations('auth.reset');
  const register = useTranslations('auth.register');
  const errors = useTranslations('errors');
  const locale = useLocale() as Locale;
  const [state, action, pending] = useActionState(
    updatePasswordAction.bind(null, locale),
    undefined,
  );

  if (state?.done) {
    return (
      <div className={`${ui.card} space-y-4`}>
        <h1 className="text-2xl font-bold">{t('title')}</h1>
        <Alert tone="success">{t('done')}</Alert>
        <Link href="/bookings" className={ui.buttonPrimary}>
          {t('continue')}
        </Link>
      </div>
    );
  }

  return (
    <form action={action} onSubmit={keepFieldsOnSubmit(action)} className={`${ui.card} space-y-4`}>
      <h1 className="text-2xl font-bold">{t('title')}</h1>
      {state?.errorCode && <Alert tone="error">{errors(state.errorCode)}</Alert>}
      <div>
        <label htmlFor="password" className={ui.label}>
          {t('password')}
        </label>
        <input
          id="password"
          name="password"
          type="password"
          autoComplete="new-password"
          required
          minLength={8}
          className={ui.input}
        />
        <p className={ui.hint}>{register('passwordHint')}</p>
      </div>
      <button type="submit" disabled={pending} className={`${ui.buttonPrimary} w-full`}>
        {t('submit')}
      </button>
    </form>
  );
}
