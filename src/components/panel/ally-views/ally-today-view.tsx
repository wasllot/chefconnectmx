import { CalendarCheck, CreditCard, Eye, Inbox, Sparkles } from 'lucide-react';
import { notFound } from 'next/navigation';
import { getTranslations } from 'next-intl/server';
import { AllyBookingCard } from '@/components/panel/ally-booking-card';
import { AllyTasks } from '@/components/panel/ally-tasks';
import { EmptyState } from '@/components/panel/empty-state';
import { weekdayDate } from '@/components/panel/format';
import { KpiCard } from '@/components/panel/kpi-card';
import { PageHeader, SectionTitle } from '@/components/panel/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { toLocalDateTime } from '@/domain/shared/time';
import type { Locale } from '@/domain/shared/types';
import { Link } from '@/i18n/navigation';
import { getContainer } from '@/infrastructure/container';
import { bookingHref, isReadOnly, scopeOf, sectionHref, type AllyPanelViewer } from './viewer';

/**
 * «Hoy» (pantalla de inicio del aliado): solicitudes por vencer con cuenta regresiva y botones para responder,
 * próximos eventos confirmados, reservas esperando el pago y las tareas pendientes del perfil.
 *
 * En la vista del administrador (solo lectura) es lo mismo que ve el aliado, sin saludo personal, sin botones (aceptar,
 * rechazar, check-in) y sin enlaces a sus pantallas de edición; los folios llevan al detalle de la reserva en administración.
 */
export async function AllyTodayView({
  locale,
  viewer,
}: {
  locale: Locale;
  viewer: AllyPanelViewer;
}) {
  const readOnly = isReadOnly(viewer);
  const t = await getTranslations('panel.today');
  const nav = await getTranslations('panel.nav');
  const { panels, operations, clock } = await getContainer();
  const now = clock.now();
  const [today, templates] = await Promise.all([
    panels.allyToday(scopeOf(viewer)),
    // Plantillas para el diálogo de rechazo (A-02); sin ellas el rechazo funciona igual. Solo las usa el propio aliado.
    readOnly ? Promise.resolve([]) : operations.listTemplates().catch(() => []),
  ]);
  // La API responde 404 si la cuenta ya no tiene perfil de aliado (o el aliado no existe).
  if (!today) notFound();

  const hour = Math.floor(toLocalDateTime(now).minutesOfDay / 60);
  const greeting = hour < 12 ? 'morning' : hour < 19 ? 'afternoon' : 'evening';
  const firstName = today.displayName.split(/\s+/)[0] ?? today.displayName;
  const calendarHref = sectionHref(viewer, 'calendar');

  return (
    <>
      <PageHeader
        eyebrow={weekdayDate(now, locale)}
        title={readOnly ? nav('today') : t(`greeting.${greeting}`, { name: firstName })}
        description={
          today.pending.length > 0
            ? t('pendingSummary', { count: today.pending.length })
            : t('calmSummary')
        }
        actions={
          readOnly ? (
            today.published ? (
              <Badge tone="gold">
                <Eye aria-hidden="true" />
                {t('published')}
              </Badge>
            ) : null
          ) : today.published ? (
            <Button asChild variant="secondary">
              <Link href="/ally/profile">
                <Eye aria-hidden="true" />
                {t('published')}
              </Link>
            </Button>
          ) : (
            <Button asChild variant="primary">
              <Link href="/ally/profile">
                <Sparkles aria-hidden="true" />
                {t('notPublished')}
              </Link>
            </Button>
          )
        }
      />

      <div className="mb-8 grid gap-3 sm:grid-cols-3">
        <KpiCard
          emphasis={today.pending.length > 0}
          label={t('kpi.pending')}
          value={today.pending.length}
          icon={Inbox}
          href={readOnly ? undefined : '/ally/requests'}
          hint={t('kpi.pendingHint')}
        />
        <KpiCard
          label={t('kpi.awaitingPayment')}
          value={today.awaitingPayment.length}
          icon={CreditCard}
          hint={t('kpi.awaitingPaymentHint')}
        />
        <KpiCard
          label={t('kpi.upcoming')}
          value={today.upcoming.length}
          icon={CalendarCheck}
          href={calendarHref}
          hint={t('kpi.upcomingHint')}
        />
      </div>

      {/* `grid-cols-1` (minmax(0, 1fr)): una dirección larga no ensancha la columna en móvil. */}
      <div className="grid grid-cols-1 gap-8 xl:grid-cols-[minmax(0,1fr)_360px]">
        <div className="min-w-0 space-y-10">
          <section aria-labelledby="pending-title">
            <SectionTitle id="pending-title" title={t('pending')} description={t('pendingHint')} />
            {today.pending.length === 0 ? (
              <EmptyState
                compact
                icon={Inbox}
                title={t('noPending')}
                description={today.published ? t('noPendingPublished') : t('noPendingHint')}
                action={
                  today.published || readOnly ? undefined : (
                    <Button asChild variant="primary">
                      <Link href="/ally/profile">{t('completeProfile')}</Link>
                    </Button>
                  )
                }
              />
            ) : (
              <ul className="space-y-4">
                {today.pending.map((item) => (
                  <li key={item.bookingId}>
                    <AllyBookingCard
                      item={item}
                      locale={locale}
                      now={now}
                      mode="request"
                      returnTo="/ally/today"
                      readOnly={readOnly}
                      bookingHref={bookingHref(viewer, item.folio)}
                      templates={templates.map(({ id, name, reasonCode, body }) => ({
                        id,
                        name,
                        reasonCode,
                        body,
                      }))}
                    />
                  </li>
                ))}
              </ul>
            )}
          </section>

          <section aria-labelledby="upcoming-title">
            <SectionTitle
              id="upcoming-title"
              title={t('upcoming')}
              action={
                <Link
                  href={calendarHref}
                  className="text-sm font-semibold text-brand-700 hover:underline"
                >
                  {t('openCalendar')} →
                </Link>
              }
            />
            {today.upcoming.length === 0 ? (
              <EmptyState compact icon={CalendarCheck} title={t('noUpcoming')} />
            ) : (
              <ul className="space-y-4">
                {today.upcoming.map((item) => (
                  <li key={item.bookingId}>
                    <AllyBookingCard
                      item={item}
                      locale={locale}
                      now={now}
                      mode="upcoming"
                      returnTo="/ally/today"
                      readOnly={readOnly}
                      bookingHref={bookingHref(viewer, item.folio)}
                    />
                  </li>
                ))}
              </ul>
            )}
          </section>

          {today.awaitingPayment.length > 0 && (
            <section aria-labelledby="payment-title">
              <SectionTitle
                id="payment-title"
                title={t('awaitingPayment')}
                description={t('awaitingPaymentHint')}
              />
              <ul className="space-y-4">
                {today.awaitingPayment.map((item) => (
                  <li key={item.bookingId}>
                    <AllyBookingCard
                      item={item}
                      locale={locale}
                      now={now}
                      mode="payment"
                      readOnly={readOnly}
                      bookingHref={bookingHref(viewer, item.folio)}
                    />
                  </li>
                ))}
              </ul>
            </section>
          )}
        </div>

        <aside aria-labelledby="tasks-title" className="space-y-6">
          <Card>
            <CardHeader>
              <CardTitle id="tasks-title">{t('tasks.title')}</CardTitle>
            </CardHeader>
            <CardContent>
              <AllyTasks tasks={today.tasks} readOnly={readOnly} />
            </CardContent>
          </Card>
          {!readOnly && (
            <Card className="tone-dark grain relative overflow-hidden border-night bg-night text-cream">
              <CardContent className="space-y-3">
                <p className="text-xs font-semibold tracking-[0.16em] text-brand-300 uppercase">
                  {t('tip.eyebrow')}
                </p>
                <p className="text-base leading-snug font-semibold">{t('tip.title')}</p>
                <p className="text-sm leading-relaxed text-cream/75">{t('tip.body')}</p>
                <Link
                  href="/ally/help"
                  className="inline-flex text-sm font-semibold text-brand-300 hover:underline"
                >
                  {t('tip.link')} →
                </Link>
              </CardContent>
            </Card>
          )}
        </aside>
      </div>
    </>
  );
}
