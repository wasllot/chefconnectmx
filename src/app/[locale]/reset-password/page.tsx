import type { Metadata } from 'next';
import { getTranslations, setRequestLocale } from 'next-intl/server';
import { Alert } from '@/components/alert';
import { ResetPasswordForm } from '@/components/password-forms';
import { AuthShell } from '@/components/site/sober-page';
import { ui } from '@/components/ui';
import type { Locale } from '@/domain/shared/types';
import { Link } from '@/i18n/navigation';
import { getSessionUser } from '@/web/session';

export const dynamic = 'force-dynamic';
/** Título propio en la pestaña (la página no se indexa). */
export async function generateMetadata({
  params,
}: {
  params: Promise<{ locale: string }>;
}): Promise<Metadata> {
  const { locale } = (await params) as { locale: Locale };
  const t = await getTranslations({ locale, namespace: 'auth.reset' });
  return { title: t('title'), robots: { index: false } };
}

/** Aquí se llega desde el enlace del correo, que ya abrió una sesión de recuperación. Sin sesión, el enlace venció. */
export default async function ResetPasswordPage({
  params,
}: {
  params: Promise<{ locale: Locale }>;
}) {
  const { locale } = await params;
  setRequestLocale(locale);
  const user = await getSessionUser();
  const t = await getTranslations('auth');
  const home = await getTranslations('home');

  return (
    <AuthShell
      label={t('label')}
      title={t('shellTitle')}
      facts={[home('facts.verified'), home('facts.price'), home('facts.secure')]}
    >
      {user ? (
        <ResetPasswordForm />
      ) : (
        <div className={`${ui.card} space-y-4`}>
          <Alert tone="error">{t('reset.expired')}</Alert>
          <Link href="/forgot-password" className={ui.buttonPrimary}>
            {t('forgot.submit')}
          </Link>
        </div>
      )}
    </AuthShell>
  );
}
