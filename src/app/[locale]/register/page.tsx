import type { Metadata } from 'next';
import { getTranslations, setRequestLocale } from 'next-intl/server';
import { RegisterForm } from '@/components/auth-forms';
import { AuthShell } from '@/components/site/sober-page';
import type { Locale } from '@/domain/shared/types';
import { redirect } from '@/i18n/navigation';
import { getSessionUser, homeForRole } from '@/web/session';

export const dynamic = 'force-dynamic';
/** Título propio en la pestaña (la página no se indexa). */
export async function generateMetadata({
  params,
}: {
  params: Promise<{ locale: string }>;
}): Promise<Metadata> {
  const { locale } = (await params) as { locale: Locale };
  const t = await getTranslations({ locale, namespace: 'auth.register' });
  return { title: t('title'), robots: { index: false } };
}

type Props = { params: Promise<{ locale: Locale }>; searchParams: Promise<{ next?: string }> };

export default async function RegisterPage({ params, searchParams }: Props) {
  const { locale } = await params;
  setRequestLocale(locale);
  const { next } = await searchParams;

  const current = await getSessionUser();
  if (current) redirect({ href: homeForRole(current.role), locale });

  const t = await getTranslations('auth');
  const home = await getTranslations('home');

  return (
    <AuthShell
      label={t('label')}
      title={t('shellTitle')}
      facts={[home('facts.verified'), home('facts.price'), home('facts.secure')]}
    >
      <RegisterForm next={next ?? null} />
    </AuthShell>
  );
}
