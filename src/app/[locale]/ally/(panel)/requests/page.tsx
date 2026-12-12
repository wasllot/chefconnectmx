import { CalendarCheck, CreditCard, History, Inbox, MessageSquareText } from 'lucide-react';
import { notFound } from 'next/navigation';
import { getTranslations, setRequestLocale } from 'next-intl/server';
import type { AllyBookingItem } from '@/application/read-models/panels';
import { AllyBookingCard } from '@/components/panel/ally-booking-card';
import { EmptyState } from '@/components/panel/empty-state';
import { dateTime, money } from '@/components/panel/format';
import type { RejectTemplate } from '@/components/panel/forms/reject-request-form';
import { PageHeader } from '@/components/panel/page-header';
import { BookingStatusPill } from '@/components/panel/status-pill';
import { Button } from '@/components/ui/button';
import { cn } from '@/components/ui/cn';
import { pickLocalized, type Locale } from '@/domain/shared/types';
import { Link } from '@/i18n/navigation';
import { getContainer } from '@/infrastructure/container';
import { rejectionReasonLabel } from '@/web/panel/labels';
import { requireStudio } from '@/web/panel/ally-studio';
import { first, type SearchParams } from '@/web/panel/table-query';
import { panelMetadata } from '@/web/panel/page-metadata';

export const dynamic = 'force-dynamic';
export const generateMetadata = panelMetadata('panel.nav.requests');

type Props = { params: Promise<{ locale: Locale }>; searchParams: Promise<SearchParams> };

const VIEWS = ['pending', 'payment', 'upcoming', 'history'] as const;
type InboxView = (typeof VIEWS)[number];

/**
 * Solicitudes: bandeja con estados de pipeline y plazo (RF-09, A-02). Los grupos los arma la API
 * (`GET /panel/ally/requests`) con el detalle completo para decidir: alergias, lugar, platillos elegidos y notas. Por
 * responder (cuenta regresiva, aceptar o rechazar con motivo y plantilla), esperando pago, confirmadas (con el check-in del
 * día del evento) e historial (con el motivo de cada rechazo).
 */
export default async function AllyRequestsPage({ params, searchParams }: Props) {
  const { locale } = await params;
  setRequestLocale(locale);
  await requireStudio(locale, '/ally/requests');
  const query = await searchParams;

  const t = await getTranslations('panel.allyRequests');
  const legacy = await getTranslations('allyRequests');
  const rejection = await rejectionReasonLabel();
  const { operations, clock } = await getContainer();
  const now = clock.now();
  const [requests, templates] = await Promise.all([
    operations.allyRequests(),
    // Sin plantillas (o si fallan) el rechazo funciona igual.
    operations.listTemplates().catch(() => []),
  ]);
  // La API responde 404 si la cuenta ya no tiene perfil de aliado.
  if (!requests) notFound();

  const groups: Readonly<Record<InboxView, readonly AllyBookingItem[]>> = {
    pending: requests.pending,
    payment: requests.awaitingPayment,
    upcoming: requests.upcoming,
    history: requests.history,
  };
  const rejectTemplates: RejectTemplate[] = templates.map((template) => ({
    id: template.id,
    name: template.name,
    reasonCode: template.reasonCode,
    body: template.body,
  }));
  const current = VIEWS.find((view) => view === first(query['view'])) ?? 'pending';
  const icons = { pending: Inbox, payment: CreditCard, upcoming: CalendarCheck, history: History };

  return (
    <>
      <PageHeader
        title={legacy('title')}
        description={t('description')}
        actions={
          <Button asChild variant="secondary">
            <Link href="/ally/requests/templates">
              <MessageSquareText aria-hidden="true" />
              {t('templates')}
            </Link>
          </Button>
        }
      />

      <nav aria-label={t('views')} className="mb-6 flex flex-wrap gap-2">
        {VIEWS.map((view) => {
          const Icon = icons[view];
          const active = view === current;
          return (
            <Link
              key={view}
              href={view === 'pending' ? '/ally/requests' : `/ally/requests?view=${view}`}
              aria-current={active ? 'page' : undefined}
              className={cn(
                'inline-flex min-h-10 items-center gap-2 rounded-full border px-4 text-sm font-medium transition-colors',
                active
                  ? 'border-night bg-night text-cream'
                  : 'border-line bg-white text-stone hover:border-brand-300 hover:text-ink',
              )}
            >
              <Icon
                className={cn('size-4', active ? 'text-brand-300' : 'text-stone')}
                aria-hidden="true"
              />
              {t(`tabs.${view}`)}
              <span
                className={cn(
                  'rounded-full px-1.5 text-xs font-semibold tabular-nums',
                  active ? 'bg-brand-500 text-night' : 'bg-bone text-stone',
                )}
              >
                {groups[view].length}
              </span>
            </Link>
          );
        })}
      </nav>

      {groups[current].length === 0 ? (
        <EmptyState
          icon={icons[current]}
          title={t(`empty.${current}`)}
          description={current === 'pending' ? t('emptyPendingHint') : undefined}
          action={
            current === 'pending' ? (
              <>
                <Button asChild variant="secondary">
                  <Link href="/ally/availability">{t('checkAvailability')}</Link>
                </Button>
                <Button asChild variant="primary">
                  <Link href="/ally/profile">{t('improveProfile')}</Link>
                </Button>
              </>
            ) : undefined
          }
        />
      ) : current === 'history' ? (
        <ul className="overflow-hidden rounded-2xl border border-line bg-white">
          {groups.history.map((item) => {
            const reason = item.status === 'rejected' ? rejection(item.rejectionReason) : null;
            return (
              <li
                key={item.bookingId}
                className="flex flex-wrap items-center gap-4 border-b border-line/70 px-5 py-3.5 last:border-b-0"
              >
                <div className="min-w-0 flex-1">
                  <p className="text-sm font-semibold text-ink">
                    {pickLocalized(item.packageName, locale)} ·{' '}
                    {legacy('guestsCount', { count: item.guests })}
                  </p>
                  <p className="text-xs text-stone">
                    {dateTime(item.startsAt, locale)} · {item.zoneName} · {item.dinerName}
                  </p>
                  {reason && (
                    <p className="mt-1 text-xs text-stone">{t('rejectedBecause', { reason })}</p>
                  )}
                </div>
                <span className="text-sm font-semibold text-ink tabular-nums">
                  {money(item.allyPayout, locale)}
                </span>
                <BookingStatusPill status={item.status} />
                <Link
                  href={`/bookings/${item.folio}`}
                  className="text-sm font-semibold text-brand-700 hover:underline"
                >
                  {item.folio}
                </Link>
              </li>
            );
          })}
        </ul>
      ) : (
        <ul className="space-y-4">
          {groups[current].map((item) => (
            <li key={item.bookingId}>
              <AllyBookingCard
                item={item}
                locale={locale}
                now={now}
                templates={rejectTemplates}
                mode={
                  current === 'pending' ? 'request' : current === 'payment' ? 'payment' : 'upcoming'
                }
              />
            </li>
          ))}
        </ul>
      )}
    </>
  );
}
