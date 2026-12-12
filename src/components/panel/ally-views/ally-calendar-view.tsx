import { CalendarCog, CalendarX2 } from 'lucide-react';
import { notFound } from 'next/navigation';
import { getTranslations } from 'next-intl/server';
import type { CalendarItem } from '@/components/panel/ally-calendar';
import { AllyCalendarLazy } from '@/components/panel/ally-calendar-lazy';
import { AllyTabs } from '@/components/panel/ally-tabs';
import { addLocalDays, todayLocal } from '@/components/panel/format';
import { PageHeader } from '@/components/panel/page-header';
import { BOOKING_TONES } from '@/components/panel/status-pill';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { pickLocalized, type Locale } from '@/domain/shared/types';
import { Link } from '@/i18n/navigation';
import { getContainer } from '@/infrastructure/container';
import { localDate, type SearchParams } from '@/web/panel/table-query';
import { bookingsPath, isReadOnly, scopeOf, type AllyPanelViewer } from './viewer';

const SHOWN = ['requested', 'accepted', 'confirmed', 'completed', 'settled'] as const;
const MAX_DAYS = 100;

/** Rango a cargar: el de la URL (hasta 100 días) o el mes actual con margen para la cuadrícula de 6 semanas. */
function loadRange(
  params: SearchParams,
  today: string,
): { from: string; to: string; initial: string } {
  const from = localDate(params['from']);
  const to = localDate(params['to']);
  if (from && to && from <= to) {
    const days = (Date.parse(`${to}T00:00:00Z`) - Date.parse(`${from}T00:00:00Z`)) / 86_400_000;
    if (days <= MAX_DAYS) return { from, to, initial: addLocalDays(from, Math.floor(days / 2)) };
  }
  const monthStart = `${today.slice(0, 8)}01`;
  return { from: addLocalDays(monthStart, -7), to: addLocalDays(monthStart, 45), initial: today };
}

/**
 * Calendario del aliado: sus reservas (solicitadas, por pagar, confirmadas y realizadas), su horario semanal y las
 * fechas bloqueadas, en una vista mensual, semanal o de lista. La disponibilidad se edita en su pantalla; la vista del
 * administrador (solo lectura) no lleva ese botón ni las pestañas de disponibilidad, y cada evento abre el detalle de la
 * reserva en administración.
 */
export async function AllyCalendarView({
  locale,
  viewer,
  query,
}: {
  locale: Locale;
  viewer: AllyPanelViewer;
  query: SearchParams;
}) {
  const readOnly = isReadOnly(viewer);
  const t = await getTranslations('panel.calendar');
  const status = await getTranslations('panel.bookingStatus');
  const { panels, clock } = await getContainer();
  const range = loadRange(query, todayLocal(clock.now()));

  const data = await panels.allyCalendar({ from: range.from, to: range.to }, scopeOf(viewer));
  // La API responde 404 si la cuenta ya no tiene perfil de aliado (o el aliado no existe).
  if (!data) notFound();

  const items: CalendarItem[] = data.events.map((event) => ({
    id: event.bookingId,
    folio: event.folio,
    title: `${pickLocalized(event.packageName, locale)} · ${event.guests} · ${event.zoneName}`,
    start: event.startsAt.toISOString(),
    end: event.endsAt.toISOString(),
    status: event.status,
  }));

  return (
    <>
      <PageHeader
        title={t('title')}
        description={t('description')}
        actions={
          readOnly ? undefined : (
            <Button asChild variant="secondary">
              <Link href="/ally/availability">
                <CalendarCog aria-hidden="true" />
                {t('editAvailability')}
              </Link>
            </Button>
          )
        }
      >
        {!readOnly && <AllyTabs section="calendar" />}
      </PageHeader>

      <div className="mb-4 flex flex-wrap items-center gap-2" aria-label={t('legend')}>
        {SHOWN.filter((s) => s !== 'settled').map((s) => (
          <Badge key={s} tone={BOOKING_TONES[s]} dot>
            {status(s)}
          </Badge>
        ))}
        <Badge tone="danger">
          <CalendarX2 aria-hidden="true" />
          {t('blockedCount', { count: data.blockedDates.length })}
        </Badge>
      </div>

      <Card>
        <CardContent>
          <AllyCalendarLazy
            items={items}
            windows={data.windows}
            blockedDates={data.blockedDates}
            loadedFrom={range.from}
            loadedTo={range.to}
            initialDate={range.initial}
            bookingsPath={bookingsPath(viewer)}
          />
        </CardContent>
      </Card>

      {data.windows.length === 0 && <p className="mt-4 text-sm text-warning">{t('noWindows')}</p>}
    </>
  );
}
