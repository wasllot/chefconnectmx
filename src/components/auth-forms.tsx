'use client';

import { useLocale, useTranslations } from 'next-intl';
import { useActionState } from 'react';
import { keepFieldsOnSubmit } from '@/components/keep-fields-on-submit';
import type { Locale } from '@/domain/shared/types';
import { Link } from '@/i18n/navigation';
import { loginAction, registerAction } from '@/web/actions/auth';
import { Alert } from './alert';
import { ui } from './ui';

export function LoginForm({ next }: { next: string | null }) {
  const t = useTranslations('auth.login');
  const nav = useTranslations('nav');
  const errors = useTranslations('errors');
  const locale = useLocale() as Locale;
  const [state, action, pending] = useActionState(loginAction.bind(null, locale), undefined);

  return (
    <form action={action} onSubmit={keepFieldsOnSubmit(action)} className={`${ui.card} space-y-4`}>
      <h1 className="text-2xl font-bold">{t('title')}</h1>
      {state?.errorCode && <Alert tone="error">{errors(state.errorCode)}</Alert>}
      {next && <input type="hidden" name="next" value={next} />}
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
      <div>
        <label htmlFor="password" className={ui.label}>
          {t('password')}
        </label>
        <input
          id="password"
          name="password"
          type="password"
          autoComplete="current-password"
          required
          className={ui.input}
        />
      </div>
      <button type="submit" disabled={pending} className={`${ui.buttonPrimary} w-full`}>
        {t('submit')}
      </button>
      <p className="text-center text-sm">
        <Link href="/forgot-password" className="font-medium text-brand-800 hover:underline">
          {nav('forgot')}
        </Link>
      </p>
      <p className="text-center text-sm text-muted">
        {t('noAccount')}{' '}
        <Link
          href={next ? { pathname: '/register', query: { next } } : '/register'}
          className="font-semibold text-brand-800 hover:underline"
        >
          {t('createAccount')}
        </Link>
      </p>
    </form>
  );
}

export function RegisterForm({ next }: { next: string | null }) {
  const t = useTranslations('auth.register');
  const loginLabels = useTranslations('auth.login');
  const errors = useTranslations('errors');
  const locale = useLocale() as Locale;
  const [state, action, pending] = useActionState(registerAction.bind(null, locale), undefined);

  if (state?.verifyEmail) {
    return (
      <div className={`${ui.card} space-y-4`}>
        <h1 className="text-2xl font-bold">{t('title')}</h1>
        <Alert tone="success">{t('verifyEmail')}</Alert>
      </div>
    );
  }

  return (
    <form action={action} onSubmit={keepFieldsOnSubmit(action)} className={`${ui.card} space-y-4`}>
      <div>
        <h1 className="text-2xl font-bold">{t('title')}</h1>
        <p className="mt-1 text-sm text-muted">{t('subtitle')}</p>
      </div>
      {state?.errorCode && <Alert tone="error">{errors(state.errorCode)}</Alert>}
      {next && <input type="hidden" name="next" value={next} />}
      <div>
        <label htmlFor="fullName" className={ui.label}>
          {t('name')}
        </label>
        <input
          id="fullName"
          name="fullName"
          autoComplete="name"
          required
          minLength={2}
          className={ui.input}
        />
      </div>
      <div className="grid gap-4 sm:grid-cols-2">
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
        <div>
          <label htmlFor="phone" className={ui.label}>
            {t('phone')}
          </label>
          <input
            id="phone"
            name="phone"
            type="tel"
            autoComplete="tel"
            required
            minLength={7}
            className={ui.input}
          />
        </div>
      </div>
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
        <p className={ui.hint}>{t('passwordHint')}</p>
      </div>
      <label className="flex cursor-pointer items-start gap-2 text-sm">
        <input type="checkbox" name="terms" required className="mt-0.5 h-4 w-4 accent-brand-700" />
        <span>
          {t.rich('terms', {
            terms: (chunks) => (
              <Link
                href="/legal/terms"
                target="_blank"
                className="font-medium text-brand-800 underline"
              >
                {chunks}
              </Link>
            ),
            privacy: (chunks) => (
              <Link
                href="/legal/privacy"
                target="_blank"
                className="font-medium text-brand-800 underline"
              >
                {chunks}
              </Link>
            ),
          })}
        </span>
      </label>
      <button type="submit" disabled={pending} className={`${ui.buttonPrimary} w-full`}>
        {t('submit')}
      </button>
      <p className="text-center text-sm text-muted">
        {t('haveAccount')}{' '}
        <Link
          href={next ? { pathname: '/login', query: { next } } : '/login'}
          className="font-semibold text-brand-800 hover:underline"
        >
          {loginLabels('title')}
        </Link>
      </p>
    </form>
  );
}
