import type { Metadata } from 'next';
import { getTranslations, setRequestLocale } from 'next-intl/server';
import { StatusBadge } from '@/components/status-badge';
import { SoberPage } from '@/components/site/sober-page';
import { ui } from '@/components/ui';
import { pickLocalized, type Locale } from '@/domain/shared/types';
import { Link } from '@/i18n/navigation';
import { getContainer } from '@/infrastructure/container';
import { formatShortDateTime } from '@/web/format';
import { requireUser } from '@/web/session';

export const dynamic = 'force-dynamic';
/** Título propio en la pestaña (la página no se indexa). */
export async function generateMetadata({
  params,
}: {
  params: Promise<{ locale: string }>;
}): Promise<Metadata> {
  const { locale } = (await params) as { locale: Locale };
  const t = await getTranslations({ locale, namespace: 'bookings' });
  return { title: t('title'), robots: { index: false } };
}

type Props = { params: Promise<{ locale: Locale }> };

export default async function BookingsPage({ params }: Props) {
  const { locale } = await params;
  setRequestLocale(locale);
  const user = await requireUser(locale, '/bookings');
  const t = await getTranslations('bookings');

  const { queries } = await getContainer();
  const views = await queries.listForDiner(user.id);

  return (
    <SoberPage label={t('label')} title={t('title')}>
      {views.length === 0 ? (
        <div className="space-y-5">
          <p className="text-stone">{t('empty')}</p>
          <Link href="/allies" className={ui.buttonPrimary}>
            {t('browse')}
          </Link>
        </div>
      ) : (
        <ul className="border-t border-ink/10">
          {views.map(({ booking, ally, package: pkg }) => (
            <li key={booking.id}>
              <Link
                href={`/bookings/${booking.props.folio}`}
                className="block border-b border-ink/10 py-5 transition-colors hover:bg-white/70 sm:px-4"
              >
                <div className="flex flex-wrap items-center justify-between gap-3">
                  <div>
                    <p className="text-title">{ally.displayName}</p>
                    <p className="mt-1 text-sm text-stone">
                      {pickLocalized(pkg.name, locale)} ·{' '}
                      {formatShortDateTime(booking.props.startsAt, locale)}
                    </p>
                  </div>
                  <StatusBadge status={booking.status} />
                </div>
                <p className="mt-3 flex justify-between text-sm text-stone">
                  <span>
                    {t('folio')}: {booking.props.folio}
                  </span>
                  <span className="tabular font-semibold text-ink">
                    {booking.props.total.format(locale)}
                  </span>
                </p>
              </Link>
            </li>
          ))}
        </ul>
      )}
    </SoberPage>
  );
}
