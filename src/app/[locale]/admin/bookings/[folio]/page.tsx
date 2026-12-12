import {
  Ban,
  Banknote,
  CalendarCheck,
  CalendarX2,
  CircleCheck,
  Clock,
  CreditCard,
  ExternalLink,
  FileText,
  HandCoins,
  Hourglass,
  Inbox,
  ScrollText,
  ShieldAlert,
  Star,
  XCircle,
  type LucideIcon,
} from 'lucide-react';
import { getTranslations, setRequestLocale } from 'next-intl/server';
import { notFound } from 'next/navigation';
import type { TimelineEvent } from '@/application/read-models/panels';
import { BookingOperationsCard } from '@/components/booking/booking-operations-card';
import { dateTime, money } from '@/components/panel/format';
import { PageHeader } from '@/components/panel/page-header';
import { BookingStatusPill } from '@/components/panel/status-pill';
import { Timeline, type TimelineEntry } from '@/components/panel/timeline';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { NativeSelect } from '@/components/ui/field';
import { pickLocalized, type Locale } from '@/domain/shared/types';
import { Link } from '@/i18n/navigation';
import { getContainer } from '@/infrastructure/container';
import { cancelBookingFromDetailAction } from '@/web/actions/panel';
import { refundReasonLabel, rejectionReasonLabel } from '@/web/panel/labels';
import { requireUser } from '@/web/session';
import { panelMetadata } from '@/web/panel/page-metadata';

export const dynamic = 'force-dynamic';
export const generateMetadata = panelMetadata('panel.nav.bookings', { param: 'folio' });

type Props = { params: Promise<{ locale: Locale; folio: string }> };

const CANCELLABLE = ['requested', 'accepted', 'confirmed'] as const;

type EventKey =
  | 'requested'
  | 'accepted'
  | 'rejected'
  | 'expired'
  | 'paid'
  | 'completed'
  | 'settled'
  | 'cancelled'
  | 'payment'
  | 'refundCreated'
  | 'refundExecuted'
  | 'claimOpened'
  | 'claimResolved'
  | 'review'
  | 'payout'
  | 'audit';

const EVENT_STYLE: Readonly<
  Record<
    string,
    { readonly key: EventKey; readonly icon: LucideIcon; readonly tone: TimelineEntry['tone'] }
  >
> = {
  'booking.requested': { key: 'requested', icon: Inbox, tone: 'gold' },
  'booking.accepted': { key: 'accepted', icon: CalendarCheck, tone: 'info' },
  'booking.rejected': { key: 'rejected', icon: XCircle, tone: 'neutral' },
  'booking.expired': { key: 'expired', icon: Hourglass, tone: 'neutral' },
  'booking.paid': { key: 'paid', icon: CreditCard, tone: 'success' },
  'booking.completed': { key: 'completed', icon: CircleCheck, tone: 'success' },
  'booking.settled': { key: 'settled', icon: Banknote, tone: 'gold' },
  'booking.cancelled': { key: 'cancelled', icon: CalendarX2, tone: 'danger' },
  payment: { key: 'payment', icon: CreditCard, tone: 'info' },
  'refund.created': { key: 'refundCreated', icon: HandCoins, tone: 'warning' },
  'refund.executed': { key: 'refundExecuted', icon: HandCoins, tone: 'success' },
  'claim.opened': { key: 'claimOpened', icon: ShieldAlert, tone: 'danger' },
  'claim.resolved': { key: 'claimResolved', icon: ShieldAlert, tone: 'success' },
  review: { key: 'review', icon: Star, tone: 'gold' },
  payout: { key: 'payout', icon: Banknote, tone: 'success' },
  audit: { key: 'audit', icon: ScrollText, tone: 'neutral' },
};

/**
 * Detalle de una reserva para soporte: resumen, personas, acciones del administrador (cancelar en nombre de una parte
 * o conceder fuerza mayor) y el historial completo por folio (fechas, pagos, reembolsos, reclamación, reseña,
 * liquidación y bitácora).
 */
export default async function AdminBookingDetailPage({ params }: Props) {
  const { locale, folio } = await params;
  setRequestLocale(locale);
  await requireUser(locale, `/admin/bookings/${folio}`, ['admin']);

  const t = await getTranslations('panel.bookingDetail');
  const types = await getTranslations('allyTypes');
  const roles = await getTranslations('panel.roles');
  const cancel = await getTranslations('admin.bookings');
  const refundReason = await refundReasonLabel();
  const rejection = await rejectionReasonLabel();
  const { queries, panels } = await getContainer();

  const [view, timeline] = await Promise.all([
    queries.getViewByFolio(decodeURIComponent(folio)),
    panels.timeline(decodeURIComponent(folio)),
  ]);
  if (!view) notFound();
  const { booking, diner, ally, package: pkg, zone } = view;
  const p = booking.props;

  const describe = (event: TimelineEvent): string | null => {
    const d = event.detail;
    const amount = typeof d['amount'] === 'number' ? money(d['amount'], locale) : null;
    switch (event.kind) {
      case 'booking.requested':
        return t('details.requested', {
          guests: Number(d['guests'] ?? p.guests),
          total: money(Number(d['total'] ?? p.total.cents), locale),
        });
      case 'booking.rejected':
        return rejection(typeof d['reason'] === 'string' ? d['reason'] : null);
      case 'booking.cancelled':
        return d['cancelledBy'] === 'diner' || d['cancelledBy'] === 'ally'
          ? t('details.cancelledBy', { party: t(`party.${d['cancelledBy']}`) })
          : null;
      case 'payment':
        return [
          d['providerPaymentId'],
          amount,
          typeof d['status'] === 'string' ? d['status'] : null,
          d['anomaly'] ? t('details.anomaly', { anomaly: String(d['anomaly']) }) : null,
        ]
          .filter(Boolean)
          .join(' · ');
      case 'refund.created':
      case 'refund.executed':
        return [amount, typeof d['reason'] === 'string' ? refundReason(d['reason']) : null]
          .filter(Boolean)
          .join(' · ');
      case 'claim.opened':
        return typeof d['description'] === 'string' ? d['description'] : null;
      case 'claim.resolved':
        return typeof d['resolution'] === 'string' ? d['resolution'] : null;
      case 'review':
        return [
          `${'★'.repeat(Number(d['rating'] ?? 0))}`,
          typeof d['comment'] === 'string' ? d['comment'] : null,
          d['visible'] === false ? t('details.hidden') : null,
        ]
          .filter(Boolean)
          .join(' · ');
      case 'payout':
        return [amount, typeof d['transferReference'] === 'string' ? d['transferReference'] : null]
          .filter(Boolean)
          .join(' · ');
      case 'audit':
        return typeof d['action'] === 'string' ? d['action'] : null;
      default:
        return null;
    }
  };

  const entries: TimelineEntry[] = (timeline?.events ?? []).map((event, index) => {
    const style = EVENT_STYLE[event.kind];
    const description = describe(event);
    return {
      id: `${event.kind}-${index}`,
      when: dateTime(event.at, locale),
      dateTime: event.at.toISOString(),
      icon: style?.icon ?? FileText,
      tone: style?.tone ?? 'neutral',
      title: style ? t(`events.${style.key}`) : event.kind,
      description: description ?? undefined,
      meta: event.actor
        ? t('by', { name: event.actor.fullName, role: roles(event.actor.role) })
        : undefined,
    };
  });

  const facts: ReadonlyArray<readonly [string, string]> = [
    [t('facts.startsAt'), dateTime(p.startsAt, locale)],
    [t('facts.endsAt'), dateTime(p.endsAt, locale)],
    [t('facts.guests'), String(p.guests)],
    [t('facts.zone'), zone.name],
    [t('facts.address'), p.address],
    [t('facts.createdAt'), dateTime(p.createdAt, locale)],
    [t('facts.acceptBy'), dateTime(p.acceptanceDeadline, locale)],
    ...(p.paymentDeadline
      ? [[t('facts.payBy'), dateTime(p.paymentDeadline, locale)] as const]
      : []),
  ];

  return (
    <>
      <PageHeader
        eyebrow={t('eyebrow')}
        title={
          <span className="flex flex-wrap items-center gap-3">
            {p.folio}
            <BookingStatusPill status={booking.status} />
          </span>
        }
        description={`${pickLocalized(pkg.name, locale)} · ${ally.displayName} · ${diner.fullName}`}
        actions={
          <Button asChild variant="secondary">
            <Link href={`/bookings/${p.folio}`}>
              <ExternalLink aria-hidden="true" />
              {t('openBooking')}
            </Link>
          </Button>
        }
      />

      <div className="grid gap-6 xl:grid-cols-[minmax(0,1fr)_380px]">
        <Card>
          <CardHeader>
            <div>
              <CardTitle>{t('timeline')}</CardTitle>
              <CardDescription>{t('timelineDescription')}</CardDescription>
            </div>
          </CardHeader>
          <CardContent>
            {entries.length === 0 ? (
              <p className="text-sm text-stone">{t('noEvents')}</p>
            ) : (
              <Timeline entries={entries} label={t('timeline')} />
            )}
          </CardContent>
        </Card>

        <div className="space-y-6">
          <Card>
            <CardHeader>
              <CardTitle>{t('summary')}</CardTitle>
            </CardHeader>
            <CardContent className="space-y-5">
              <dl className="grid grid-cols-3 gap-2 rounded-xl bg-cream p-3 text-center">
                {(
                  [
                    [t('money.total'), money(p.total, locale)],
                    [t('money.commission'), money(p.commission, locale)],
                    [t('money.allyPayout'), money(p.allyPayout, locale)],
                  ] as const
                ).map(([label, value]) => (
                  <div key={label}>
                    <dt className="text-xs text-stone">{label}</dt>
                    <dd className="mt-0.5 text-sm font-semibold text-ink tabular-nums">{value}</dd>
                  </div>
                ))}
              </dl>
              <dl className="space-y-2.5 text-sm">
                {facts.map(([label, value]) => (
                  <div key={label} className="grid grid-cols-[8rem_1fr] gap-3">
                    <dt className="text-stone">{label}</dt>
                    <dd className="text-ink">{value}</dd>
                  </div>
                ))}
              </dl>
              {/* Las restricciones alimentarias y las alergias van en la tarjeta de operación, debajo. */}
              {p.notes && (
                <p className="rounded-lg bg-cream px-3 py-2 text-sm text-ink">
                  <span className="font-semibold">{t('notes')}: </span>
                  {p.notes}
                </p>
              )}
            </CardContent>
          </Card>

          <BookingOperationsCard props={p} locale={locale} variant="panel" viewer="admin" />

          <Card>
            <CardHeader>
              <CardTitle>{t('people')}</CardTitle>
            </CardHeader>
            <CardContent className="space-y-4 text-sm">
              <div>
                <p className="text-xs font-semibold tracking-wide text-stone uppercase">
                  {t('diner')}
                </p>
                <p className="mt-1 font-medium text-ink">{diner.fullName}</p>
                <p className="text-stone">
                  <a href={`mailto:${diner.email}`} className="hover:underline">
                    {diner.email}
                  </a>{' '}
                  · {diner.phone}
                </p>
              </div>
              <div>
                <p className="text-xs font-semibold tracking-wide text-stone uppercase">
                  {t('ally')}
                </p>
                <p className="mt-1 font-medium text-ink">
                  {ally.displayName}{' '}
                  <span className="font-normal text-stone">· {types(ally.type)}</span>
                </p>
                <p className="text-stone">
                  <a href={`mailto:${ally.email}`} className="hover:underline">
                    {ally.email}
                  </a>
                </p>
              </div>
            </CardContent>
          </Card>

          {(CANCELLABLE as readonly string[]).includes(booking.status) && (
            <Card>
              <CardHeader>
                <div>
                  <CardTitle>{t('actions')}</CardTitle>
                  <CardDescription>{t('actionsDescription')}</CardDescription>
                </div>
              </CardHeader>
              <CardContent className="space-y-4">
                <form
                  action={cancelBookingFromDetailAction.bind(
                    null,
                    locale,
                    booking.id,
                    p.folio,
                    'standard',
                  )}
                  className="flex flex-wrap items-end gap-2"
                >
                  <label className="min-w-40 flex-1">
                    <span className="mb-1.5 block text-sm font-medium text-ink">
                      {cancel('cancelAs')}
                    </span>
                    <NativeSelect name="party" defaultValue="diner">
                      <option value="diner">{cancel('diner')}</option>
                      <option value="ally">{cancel('ally')}</option>
                    </NativeSelect>
                  </label>
                  <Button type="submit" variant="danger">
                    <Ban aria-hidden="true" />
                    {cancel('cancel')}
                  </Button>
                </form>
                {booking.status === 'confirmed' && (
                  <form
                    action={cancelBookingFromDetailAction.bind(
                      null,
                      locale,
                      booking.id,
                      p.folio,
                      'force_majeure',
                    )}
                  >
                    <Button type="submit" variant="secondary" className="w-full">
                      <Clock aria-hidden="true" />
                      {cancel('forceMajeure')}
                    </Button>
                  </form>
                )}
              </CardContent>
            </Card>
          )}
        </div>
      </div>
    </>
  );
}
