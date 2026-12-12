import type { Metadata } from 'next';
import { getTranslations, setRequestLocale } from 'next-intl/server';
import { Alert } from '@/components/alert';
import { LoginForm } from '@/components/auth-forms';
import { AuthShell } from '@/components/site/sober-page';
import type { Locale } from '@/domain/shared/types';
import { redirect } from '@/i18n/navigation';
import { getContainer } from '@/infrastructure/container';
import { getSessionUser, homeForRole } from '@/web/session';

export const dynamic = 'force-dynamic';
/** Título propio en la pestaña (la página no se indexa). */
export async function generateMetadata({
  params,
}: {
  params: Promise<{ locale: string }>;
}): Promise<Metadata> {
  const { locale } = (await params) as { locale: Locale };
  const t = await getTranslations({ locale, namespace: 'auth.login' });
  return { title: t('title'), robots: { index: false } };
}

type Props = {
  params: Promise<{ locale: Locale }>;
  searchParams: Promise<{ next?: string; error?: string }>;
};

// Cuentas sembradas solo para desarrollo local; la contraseña común vive en el archivo de datos de demostración.
const DEMO_ACCOUNTS = [
  'comensal@chefconnect.test',
  'mariana@chefconnect.test',
  'diego@chefconnect.test',
  'admin@chefconnect.test',
  'editor@chefconnect.test',
];

export default async function LoginPage({ params, searchParams }: Props) {
  const { locale } = await params;
  setRequestLocale(locale);
  const { next, error } = await searchParams;

  const current = await getSessionUser();
  if (current) redirect({ href: homeForRole(current.role), locale });

  const { dev } = await getContainer();
  const t = await getTranslations('auth');
  const home = await getTranslations('home');

  return (
    <AuthShell
      label={t('label')}
      title={t('shellTitle')}
      facts={[home('facts.verified'), home('facts.price'), home('facts.secure')]}
    >
      {error === 'link' && (
        <div className="mb-4">
          <Alert tone="error">{t('reset.expired')}</Alert>
        </div>
      )}
      <LoginForm next={next ?? null} />
      {dev && (
        <aside className="mt-6 rounded-lg border border-dashed border-warning/40 bg-white p-4 text-sm text-ink">
          <p className="font-semibold">{t('demoTitle')}</p>
          <ul className="mt-2 list-inside list-disc font-mono text-xs">
            {DEMO_ACCOUNTS.map((email) => (
              <li key={email}>{email}</li>
            ))}
          </ul>
          <p className="mt-2 text-xs">{t('demoHint')}</p>
        </aside>
      )}
    </AuthShell>
  );
}
