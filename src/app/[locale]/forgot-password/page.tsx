import type { Metadata } from 'next';
import { getTranslations, setRequestLocale } from 'next-intl/server';
import { ForgotPasswordForm } from '@/components/password-forms';
import { AuthShell } from '@/components/site/sober-page';
import type { Locale } from '@/domain/shared/types';

export const dynamic = 'force-dynamic';
/** Título propio en la pestaña (la página no se indexa). */
export async function generateMetadata({
  params,
}: {
  params: Promise<{ locale: string }>;
}): Promise<Metadata> {
  const { locale } = (await params) as { locale: Locale };
  const t = await getTranslations({ locale, namespace: 'auth.forgot' });
  return { title: t('title'), robots: { index: false } };
}

export default async function ForgotPasswordPage({
  params,
}: {
  params: Promise<{ locale: Locale }>;
}) {
  const { locale } = await params;
  setRequestLocale(locale);
  const t = await getTranslations('auth');
  const home = await getTranslations('home');
  return (
    <AuthShell
      label={t('label')}
      title={t('shellTitle')}
      facts={[home('facts.verified'), home('facts.price'), home('facts.secure')]}
    >
      <ForgotPasswordForm />
    </AuthShell>
  );
}
