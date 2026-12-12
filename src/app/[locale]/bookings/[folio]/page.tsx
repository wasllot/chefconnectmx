import type { Metadata } from 'next';
import { getTranslations, setRequestLocale } from 'next-intl/server';
import { notFound } from 'next/navigation';
import { Alert } from '@/components/alert';
import { BookingOperationsCard } from '@/components/booking/booking-operations-card';
import { DinerClaims } from '@/components/claims/diner-claims';
import { Flash } from '@/components/flash';
import { PaymentGuaranteeSummary } from '@/components/payment-guarantee';
import { StatusBadge } from '@/components/status-badge';
import { TrackEvent, TrackedLink } from '@/components/track';
import { SoberPage } from '@/components/site/sober-page';
import { ui } from '@/components/ui';
import { allyTypeUrlSegment } from '@/domain/ally/ally-type';
import { CLAIM_TYPES, canOpenClaim } from '@/domain/booking/claims';
import { toLocalDateTime } from '@/domain/shared/time';
import { pickLocalized, type Locale } from '@/domain/shared/types';
import { Link } from '@/i18n/navigation';
import { getContainer } from '@/infrastructure/container';
import { cancelBookingAction } from '@/web/actions/booking';
import { rescheduleAction, submitReviewAction } from '@/web/actions/diner';
import { formatDateTime } from '@/web/format';
import { requireUser } from '@/web/session';

export const dynamic = 'force-dynamic';
/** «Folio CCMX-…» en la pestaña (la página no se indexa). */
export async function generateMetadata({
  params,
}: {
  params: Promise<{ locale: string; folio: string }>;
}): Promise<Metadata> {
  const { locale, folio } = (await params) as { locale: Locale; folio: string };
  const t = await getTranslations({ locale, namespace: 'bookings' });
  return { title: `${t('folio')} ${folio}`, robots: { index: false } };
}

type Props = {
  params: Promise<{ locale: Locale; folio: string }>;
  searchParams: Promise<{ created?: string; payment?: string; ok?: string; error?: string }>;
};

const PAYMENT_RESULTS = ['success', 'failure', 'pending'] as const;
const CANCELLABLE = ['requested', 'accepted', 'confirmed'] as const;

export default async function BookingDetailPage({ params, searchParams }: Props) {
  const { locale, folio } = await params;
  setRequestLocale(locale);
  const user = await requireUser(locale, `/bookings/${folio}`);
  const query = await searchParams;

  const { queries, catalog, clock, rules } = await getContainer();
  const view = await queries.getViewByFolio(folio);
  // Solo las personas de la reserva (o un admin) pueden verla; para el resto "no existe".
  if (!view || (view.diner.id !== user.id && view.ally.userId !== user.id && user.role !== 'admin'))
    notFound();

  const t = await getTranslations('bookings');
  const status = await getTranslations('status');
  const { booking, ally, package: pkg, zone } = view;
  const p = booking.props;
  const isDiner = view.diner.id === user.id || user.role === 'admin';
  const now = clock.now();

  const paymentResult = PAYMENT_RESULTS.find((r) => r === query.payment);
  const whatsapp = process.env['WHATSAPP_NUMBER'];
  const canPay =
    isDiner &&
    booking.status === 'accepted' &&
    p.checkoutUrl !== null &&
    p.paymentDeadline !== null &&
    p.paymentDeadline > now;
  const refund = p.cancellation;

  const canReview =
    isDiner &&
    (booking.status === 'completed' || booking.status === 'settled') &&
    !(await queries.hasReview(booking.id));
  const claimTypes = isDiner
    ? CLAIM_TYPES.filter((type) => canOpenClaim(booking, type, now, rules).ok)
    : [];
  const canReschedule =
    isDiner &&
    booking.status === 'confirmed' &&
    p.rescheduleUntil !== null &&
    p.rescheduleUntil > now;
  const alternatives =
    isDiner && (booking.status === 'rejected' || booking.status === 'expired')
      ? await catalog.search({
          type: ally.type,
          zoneSlug: zone.slug,
          date: toLocalDateTime(p.startsAt).date,
          guests: p.guests,
          excludeAllyId: p.allyId,
          limit: 4,
        })
      : null;

  return (
    <SoberPage
      back={{ href: isDiner ? '/bookings' : '/ally/requests', label: t('back') }}
      label={`${t('folio')} ${p.folio}`}
      title={ally.displayName}
      intro={<StatusBadge status={booking.status} />}
    >
      {paymentResult === 'success' && (
        <TrackEvent
          name="purchase"
          dedupeKey={folio}
          params={{ value: p.total.toPesos(), currency: 'MXN', transaction_id: folio }}
        />
      )}

      <div className="space-y-4">
        {query.created && <Alert tone="success">{t('created')}</Alert>}
        {paymentResult && (
          <Alert tone={paymentResult === 'failure' ? 'warning' : 'info'}>
            {t(`paymentResult.${paymentResult}`)}
          </Alert>
        )}
        <Flash
          ok={query.ok}
          error={query.error}
          messages={{
            reviewed: t('review.thanks'),
            claimed: t('claim.opened'),
            rescheduled: t('reschedule.done'),
          }}
        />
        <Alert tone="info">{status(`hint.${booking.status}`)}</Alert>
        {booking.status === 'requested' && (
          <Alert tone="warning">
            {t('answerBy', { date: formatDateTime(p.acceptanceDeadline, locale) })}
          </Alert>
        )}
        {(booking.status === 'accepted' || booking.status === 'confirmed') && p.nonRefundable && (
          <Alert tone="warning">
            {t('nonRefundable', { days: rules.cancellation.partialRefundMoreThanDays })}
          </Alert>
        )}
      </div>

      <section className={`${ui.card} mt-6`}>
        <dl className="grid gap-x-8 gap-y-4 text-sm sm:grid-cols-2">
          <div>
            <dt className="text-stone">{t('package')}</dt>
            <dd className="font-medium">{pickLocalized(pkg.name, locale)}</dd>
          </div>
          <div>
            <dt className="text-stone">{t('date')}</dt>
            <dd className="font-medium">{formatDateTime(p.startsAt, locale)}</dd>
          </div>
          <div>
            <dt className="text-stone">{t('location')}</dt>
            <dd className="font-medium">
              {p.address} · {zone.name}
            </dd>
          </div>
          <div>
            <dt className="text-stone">{t('guests')}</dt>
            <dd className="font-medium">{p.guests}</dd>
          </div>
          <div>
            <dt className="text-stone">{t('total')}</dt>
            <dd className="tabular text-lg font-bold text-ink">{p.total.format(locale)}</dd>
          </div>
        </dl>
      </section>

      <BookingOperationsCard
        props={p}
        locale={locale}
        variant="site"
        viewer={user.role === 'admin' ? 'admin' : view.diner.id === user.id ? 'diner' : 'ally'}
      />

      {canPay && p.checkoutUrl && p.paymentDeadline && (
        <section className={`${ui.card} mt-6 space-y-3`}>
          <p className="text-sm font-medium">
            {t('payBy', { date: formatDateTime(p.paymentDeadline, locale) })}
          </p>
          <TrackedLink
            event="begin_payment"
            params={{ value: p.total.toPesos(), currency: 'MXN', transaction_id: folio }}
            href={p.checkoutUrl}
            className={`${ui.buttonPrimary} ${ui.buttonLarge}`}
          >
            {t('pay')}
          </TrackedLink>
        </section>
      )}

      {/* Garantía en el pago (P-03): solo mientras la reserva espera el pago del comensal. */}
      {isDiner && booking.status === 'accepted' && <PaymentGuaranteeSummary rules={rules} />}

      {booking.status === 'confirmed' && (
        <section className={`${ui.card} mt-6 space-y-3`}>
          <p className="text-sm text-muted">{t('whatsappHint')}</p>
          {whatsapp && (
            <TrackedLink
              event="whatsapp_click"
              href={`https://wa.me/${whatsapp}?text=${encodeURIComponent(`${locale === 'es' ? 'Hola, escribo sobre mi reserva' : "Hi, I'm writing about my booking"} ${p.folio}`)}`}
              className={ui.buttonSecondary}
              rel="noopener"
            >
              {t('whatsapp')}
            </TrackedLink>
          )}
        </section>
      )}

      {booking.status === 'cancelled' && (
        <section className="mt-6 space-y-2">
          <Alert tone="info">
            {refund
              ? refund.refund.isPositive()
                ? t('refundNote', { amount: refund.refund.format(locale) })
                : t('noRefundNote')
              : t('cancelledNote')}
          </Alert>
        </section>
      )}

      {canReschedule && p.rescheduleUntil && (
        <form
          action={rescheduleAction.bind(null, locale, folio)}
          className={`${ui.card} mt-6 space-y-4`}
        >
          <h2 className="font-display text-xl font-semibold">{t('reschedule.title')}</h2>
          <p className="text-sm text-muted">
            {t('reschedule.text', { until: formatDateTime(p.rescheduleUntil, locale) })}
          </p>
          <div className="grid gap-4 sm:grid-cols-2">
            <div>
              <label htmlFor="date" className={ui.label}>
                {t('reschedule.date')}
              </label>
              <input id="date" name="date" type="date" required className={ui.input} />
            </div>
            <div>
              <label htmlFor="time" className={ui.label}>
                {t('reschedule.time')}
              </label>
              <input
                id="time"
                name="time"
                type="time"
                step={900}
                defaultValue="19:00"
                required
                className={ui.input}
              />
            </div>
          </div>
          <button type="submit" className={ui.buttonPrimary}>
            {t('reschedule.submit')}
          </button>
        </form>
      )}

      {canReview && (
        <form
          action={submitReviewAction.bind(null, locale, folio)}
          className={`${ui.card} mt-6 space-y-4`}
        >
          <h2 className="font-display text-xl font-semibold">{t('review.title')}</h2>
          <div>
            <label htmlFor="rating" className={ui.label}>
              {t('review.rating')}
            </label>
            <select id="rating" name="rating" defaultValue="5" className={`${ui.input} max-w-xs`}>
              {[5, 4, 3, 2, 1].map((count) => (
                <option key={count} value={count}>
                  {'★'.repeat(count)} · {t('review.stars', { count })}
                </option>
              ))}
            </select>
          </div>
          <div>
            <label htmlFor="comment" className={ui.label}>
              {t('review.comment')}
            </label>
            <textarea id="comment" name="comment" rows={3} maxLength={1000} className={ui.input} />
          </div>
          <button type="submit" className={ui.buttonPrimary}>
            {t('review.submit')}
          </button>
        </form>
      )}

      {/* Reclamaciones con evidencia (M-03): las abiertas por el comensal y el formulario con fotos o PDF. */}
      {isDiner && (
        <DinerClaims
          locale={locale}
          folio={folio}
          bookingId={booking.id}
          claimTypes={claimTypes}
          now={now}
        />
      )}

      {alternatives && (
        <section className={`${ui.card} mt-6 space-y-3`}>
          <h2 className="font-display text-xl font-semibold">{t('alternatives.title')}</h2>
          {alternatives.length === 0 ? (
            <p className="text-sm text-muted">{t('alternatives.none')}</p>
          ) : (
            <>
              <p className="text-sm text-muted">{t('alternatives.text')}</p>
              <ul className="divide-y divide-line">
                {alternatives.map((alternative) => (
                  <li key={alternative.id} className="flex items-center justify-between gap-3 py-3">
                    <div>
                      <p className="font-medium">{alternative.displayName}</p>
                      <p className="text-sm text-muted">
                        {alternative.priceRange
                          ? `${alternative.priceRange.from.format(locale)} – ${alternative.priceRange.to.format(locale)}`
                          : ''}
                      </p>
                    </div>
                    <Link
                      href={{
                        pathname: `/${allyTypeUrlSegment(alternative.type, locale)}/${alternative.slug}`,
                        query: { from: folio },
                      }}
                      className={ui.buttonSecondary}
                    >
                      {t('alternatives.choose')}
                    </Link>
                  </li>
                ))}
              </ul>
            </>
          )}
        </section>
      )}

      {isDiner && (CANCELLABLE as readonly string[]).includes(booking.status) && (
        <form action={cancelBookingAction.bind(null, locale, folio)} className="mt-8">
          <button type="submit" className={ui.buttonDanger}>
            {t('cancel')}
          </button>
          <p className="mt-2 text-xs text-muted">{t('cancelConfirm')}</p>
        </form>
      )}
    </SoberPage>
  );
}
