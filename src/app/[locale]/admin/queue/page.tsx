import {
  AlertTriangle,
  ArrowRight,
  Banknote,
  CircleCheck,
  HandCoins,
  ShieldAlert,
  UserPlus,
  UserX,
  type LucideIcon,
} from 'lucide-react';
import { getTranslations, setRequestLocale } from 'next-intl/server';
import { QUEUE_KINDS, type QueueItem, type QueueKind } from '@/application/read-models/panels';
import { EmptyState } from '@/components/panel/empty-state';
import { dateTime, duration, money } from '@/components/panel/format';
import { PageHeader } from '@/components/panel/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { cn } from '@/components/ui/cn';
import { ALLY_TYPES } from '@/domain/ally/ally-type';
import { CLAIM_TYPES } from '@/domain/booking/claims';
import type { Locale } from '@/domain/shared/types';
import { Link } from '@/i18n/navigation';
import { getContainer } from '@/infrastructure/container';
import { refundReasonLabel } from '@/web/panel/labels';
import { first, type SearchParams } from '@/web/panel/table-query';
import { requireUser } from '@/web/session';
import { panelMetadata } from '@/web/panel/page-metadata';

export const dynamic = 'force-dynamic';
export const generateMetadata = panelMetadata('panel.nav.queue');

type Props = { params: Promise<{ locale: Locale }>; searchParams: Promise<SearchParams> };

const KIND_ICONS: Readonly<Record<QueueKind, LucideIcon>> = {
  ally_application: UserPlus,
  claim: ShieldAlert,
  payment_anomaly: AlertTriangle,
  refund: HandCoins,
  payout: Banknote,
  attendance_unconfirmed: UserX,
};

/** Dónde se resuelve cada tipo de pendiente (la asistencia sin confirmar, en el detalle de su reserva). */
const KIND_HREF: Readonly<Record<Exclude<QueueKind, 'attendance_unconfirmed'>, string>> = {
  ally_application: '/admin/allies/applications',
  claim: '/admin/claims',
  payment_anomaly: '/admin/money',
  refund: '/admin/money',
  payout: '/admin/payouts',
};

const resolveHref = (item: QueueItem): string =>
  item.kind === 'attendance_unconfirmed'
    ? `/admin/bookings/${item.reference}`
    : KIND_HREF[item.kind];

const ANOMALIES = [
  'reference_mismatch',
  'amount_mismatch',
  'booking_not_payable',
  'duplicate_payment',
] as const;

/**
 * Cola de trabajo: todo lo que espera al equipo, con antigüedad y plazo de atención (SLA). Primero lo vencido; cada
 * renglón lleva a la pantalla donde se resuelve y, si tiene folio, al historial de la reserva. La asistencia sin confirmar
 * (a `attendanceAlertHours` del evento) muestra al aliado, su contacto y la hora del evento, y vence al empezar el evento.
 */
export default async function AdminQueuePage({ params, searchParams }: Props) {
  const { locale } = await params;
  setRequestLocale(locale);
  await requireUser(locale, '/admin/queue', ['admin']);
  const query = await searchParams;

  const t = await getTranslations('panel.queue');
  const claimTypes = await getTranslations('admin.claims.types');
  const anomalies = await getTranslations('admin.money.anomaly');
  const allyTypes = await getTranslations('allyTypes');
  const refundReason = await refundReasonLabel();
  const { panels } = await getContainer();

  const header = <PageHeader title={t('title')} description={t('description')} />;

  const queue = await panels.queue();
  const kind = QUEUE_KINDS.find((k) => k === first(query['kind'])) ?? null;
  const items = kind ? queue.items.filter((item) => item.kind === kind) : queue.items;
  const overdue = queue.items.filter((item) => item.overdue).length;
  const total = QUEUE_KINDS.reduce((sum, k) => sum + (queue.counts[k] ?? 0), 0);

  const title = (item: QueueItem): string => {
    switch (item.kind) {
      case 'claim': {
        const type = CLAIM_TYPES.find((c) => c === item.title);
        return type ? claimTypes(type) : item.title;
      }
      case 'payment_anomaly': {
        const code = ANOMALIES.find((c) => c === item.title);
        return code ? anomalies(code) : item.title;
      }
      case 'ally_application': {
        const type = ALLY_TYPES.find((c) => c === item.title);
        return type ? allyTypes(type) : item.title;
      }
      case 'refund':
        return refundReason(item.title);
      case 'attendance_unconfirmed':
        // `title` es el aliado; la hora del evento llega aparte (`startsAt`).
        return item.startsAt
          ? t('attendanceTitle', { name: item.title, date: dateTime(item.startsAt, locale) })
          : item.title;
      default:
        return item.title;
    }
  };

  return (
    <>
      {header}

      <div className="mb-6 grid gap-3 sm:grid-cols-3">
        <div className="tone-dark rounded-2xl bg-night px-5 py-4 text-cream">
          <p className="text-sm text-cream/75">{t('total')}</p>
          <p className="mt-1 text-3xl font-semibold tabular-nums">{total}</p>
        </div>
        <div
          className={cn(
            'rounded-2xl border px-5 py-4',
            overdue > 0 ? 'border-danger/25 bg-danger/5' : 'border-line bg-white',
          )}
        >
          <p className={cn('text-sm', overdue > 0 ? 'text-danger' : 'text-stone')}>
            {t('overdue')}
          </p>
          <p className="mt-1 text-3xl font-semibold text-ink tabular-nums">{overdue}</p>
        </div>
        <div className="rounded-2xl border border-line bg-white px-5 py-4">
          <p className="text-sm text-stone">{t('sla')}</p>
          <p className="mt-1 text-sm leading-relaxed text-ink">{t('slaDetail')}</p>
        </div>
      </div>

      <nav aria-label={t('filter')} className="mb-4 flex flex-wrap gap-2">
        <FilterChip href="/admin/queue" active={kind === null} label={t('all')} count={total} />
        {QUEUE_KINDS.map((k) => (
          <FilterChip
            key={k}
            href={`/admin/queue?kind=${k}`}
            active={kind === k}
            label={t(`kinds.${k}`)}
            count={queue.counts[k] ?? 0}
          />
        ))}
      </nav>

      {items.length === 0 ? (
        <EmptyState
          icon={CircleCheck}
          title={t('emptyTitle')}
          description={t('emptyDescription')}
          action={
            <Button asChild variant="secondary">
              <Link href="/admin">{t('backToOverview')}</Link>
            </Button>
          }
        />
      ) : (
        <ul className="overflow-hidden rounded-2xl border border-line bg-white">
          {items.map((item) => {
            const Icon = KIND_ICONS[item.kind];
            const left = item.slaHours - item.ageHours;
            const isFolio = /^CCMX-/.test(item.reference);
            return (
              <li
                key={`${item.kind}-${item.id}`}
                className={cn(
                  'flex flex-wrap items-center gap-4 border-b border-line/70 px-4 py-4 last:border-b-0 sm:px-5',
                  item.overdue && 'bg-danger/[0.03]',
                )}
              >
                <span
                  aria-hidden="true"
                  className={cn(
                    'flex size-10 shrink-0 items-center justify-center rounded-xl',
                    item.overdue ? 'bg-danger text-white' : 'bg-night text-brand-300',
                  )}
                >
                  <Icon className="size-4" />
                </span>
                <div className="min-w-0 flex-1">
                  <p className="flex flex-wrap items-center gap-2 text-sm">
                    <span className="text-xs font-semibold tracking-wide text-stone uppercase">
                      {t(`kinds.${item.kind}`)}
                    </span>
                    {isFolio ? (
                      <Link
                        href={`/admin/bookings/${item.reference}`}
                        className="font-semibold text-brand-700 hover:underline"
                      >
                        {item.reference}
                      </Link>
                    ) : (
                      <span className="font-semibold text-ink">{item.reference}</span>
                    )}
                  </p>
                  <p className="mt-0.5 truncate text-sm text-ink">{title(item)}</p>
                  {item.detail && (
                    <p className="mt-0.5 truncate text-xs text-stone">{item.detail}</p>
                  )}
                </div>
                {item.amount && (
                  <p className="text-sm font-semibold text-ink tabular-nums">
                    {money(item.amount, locale)}
                  </p>
                )}
                <div className="flex flex-col items-end gap-1 text-right">
                  <Badge
                    tone={
                      item.overdue ? 'danger' : left < item.slaHours / 4 ? 'warning' : 'success'
                    }
                    dot
                  >
                    {item.overdue
                      ? t('late', { time: duration(-left * 60, locale) })
                      : t('left', { time: duration(left * 60, locale) })}
                  </Badge>
                  <span className="text-xs text-stone">
                    <time dateTime={item.since.toISOString()} title={dateTime(item.since, locale)}>
                      {t('waiting', { time: duration(item.ageHours * 60, locale) })}
                    </time>
                  </span>
                </div>
                <Button asChild size="sm" variant={item.overdue ? 'primary' : 'secondary'}>
                  <Link href={resolveHref(item)}>
                    {item.kind === 'attendance_unconfirmed' ? t('viewBooking') : t('resolve')}
                    <ArrowRight aria-hidden="true" />
                  </Link>
                </Button>
              </li>
            );
          })}
        </ul>
      )}
    </>
  );
}

function FilterChip({
  href,
  active,
  label,
  count,
}: {
  href: string;
  active: boolean;
  label: string;
  count: number;
}) {
  return (
    <Link
      href={href}
      aria-current={active ? 'true' : undefined}
      className={cn(
        'inline-flex min-h-9 items-center gap-2 rounded-full border px-3.5 text-sm font-medium transition-colors',
        active
          ? 'border-night bg-night text-cream'
          : 'border-line bg-white text-stone hover:border-brand-300 hover:text-ink',
      )}
    >
      {label}
      <span
        className={cn(
          'rounded-full px-1.5 text-xs font-semibold tabular-nums',
          active ? 'bg-brand-500 text-night' : 'bg-bone text-stone',
        )}
      >
        {count}
      </span>
    </Link>
  );
}
