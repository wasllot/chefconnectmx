import type { Metadata } from 'next';
import { getTranslations, setRequestLocale } from 'next-intl/server';
import { Alert } from '@/components/alert';
import { ApplicationForm } from '@/components/application-form';
import { Flash } from '@/components/flash';
import { TrackEvent } from '@/components/track';
import { ui } from '@/components/ui';
import type { Locale } from '@/domain/shared/types';
import { Link } from '@/i18n/navigation';
import { getContainer } from '@/infrastructure/container';
import { requireUser } from '@/web/session';

export const dynamic = 'force-dynamic';

type Props = {
  params: Promise<{ locale: Locale }>;
  searchParams: Promise<{ ok?: string; error?: string }>;
};

export async function generateMetadata({ params }: Pick<Props, 'params'>): Promise<Metadata> {
  const { locale } = await params;
  const t = await getTranslations({ locale, namespace: 'apply' });
  return { title: t('title'), robots: { index: false } };
}

/** Solicitud de alta: datos, documentos y estado de la revisión del equipo. */
export default async function ApplyPage({ params, searchParams }: Props) {
  const { locale } = await params;
  setRequestLocale(locale);
  const user = await requireUser(locale, '/ally/apply');
  const query = await searchParams;

  const t = await getTranslations('apply');
  const { studio, rules } = await getContainer();
  const view = await studio.getByUserId(user.id);

  const isAlly = view && (view.status === 'approved' || view.status === 'hidden');
  const rejected = view?.status === 'rejected' ? view : null;
  const pending = view?.status === 'pending';
  const removed = view?.status === 'removed';

  return (
    <>
      {query.ok === 'submitted' && <TrackEvent name="ally_application_submitted" />}
      <p className="label text-brand-700">{t('label')}</p>
      <h1 className="mt-3 font-display text-display-m font-light">{t('title')}</h1>
      <p className="measure mt-4 text-stone">
        {t('intro', { years: rules.ally.minExperienceYears })}
      </p>
      <Link
        href="/become-an-ally"
        className="link-draw mt-3 inline-flex min-h-11 items-center gap-2 text-sm font-semibold text-brand-700"
      >
        {t('learnMore')} <span aria-hidden="true">→</span>
      </Link>
      <span aria-hidden="true" className="mt-6 mb-8 block h-px w-full bg-ink/10" />
      <div>
        <Flash ok={query.ok} error={query.error} messages={{ submitted: t('submitted') }} />
      </div>

      {isAlly && (
        <div className="space-y-4">
          <Alert tone="success">{t('approved')}</Alert>
          <Link href="/ally/profile" className={ui.buttonPrimary}>
            {t('goToPanel')}
          </Link>
        </div>
      )}
      {pending && <Alert tone="info">{t('pending')}</Alert>}
      {removed && <Alert tone="error">{t('rejectedTitle')}</Alert>}
      {rejected && (
        <div className="mb-6 space-y-2">
          <Alert tone="error">
            <strong>{t('rejectedTitle')}</strong>
            {rejected.reviewNote && (
              <span className="mt-1 block">{t('reason', { note: rejected.reviewNote })}</span>
            )}
          </Alert>
        </div>
      )}
      {(!view || rejected) && (
        <ApplicationForm
          resubmit={rejected !== null}
          defaults={{
            type: rejected?.type ?? 'chef',
            displayName: rejected?.displayName ?? '',
            years: rejected ? String(rejected.experienceYears) : '',
            languages: rejected?.languages.join(', ') ?? '',
            transport: rejected?.transport ?? '',
            certifications: rejected?.certifications ?? '',
          }}
        />
      )}
    </>
  );
}
