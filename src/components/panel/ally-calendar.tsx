'use client';

import FullCalendar from '@fullcalendar/react';
import dayGridPlugin from '@fullcalendar/react/daygrid';
import listPlugin from '@fullcalendar/react/list';
import esLocale from '@fullcalendar/react/locales/es';
import classicTheme from '@fullcalendar/react/themes/classic';
import timeGridPlugin from '@fullcalendar/react/timegrid';
import '@fullcalendar/react/skeleton.css';
import '@fullcalendar/react/themes/classic/theme.css';
import '@fullcalendar/react/themes/classic/palette.css';
import { useLocale, useTranslations } from 'next-intl';
import { useQueryStates } from 'nuqs';
import { useTransition } from 'react';
import type { BookingStatus } from '@/domain/booking/booking';
import { OPERATING_TIME_ZONE } from '@/domain/shared/time';
import { cn } from '@/components/ui/cn';
import { tableParsers } from './data-table/url-state';

export interface CalendarItem {
  readonly id: string;
  readonly folio: string;
  readonly title: string;
  readonly start: string;
  readonly end: string;
  readonly status: BookingStatus;
}

/** Margen de días que se cargan antes y después de lo visible, para no pedir datos en cada clic. */
const LOAD_PADDING_DAYS = 7;

const iso = (date: Date) => date.toISOString().slice(0, 10);
const shift = (date: Date, days: number) => new Date(date.getTime() + days * 86_400_000);

/**
 * Calendario del aliado (FullCalendar 7, tema clásico con la paleta de la marca en `panel.css`): reservas por estado,
 * horario semanal como horas laborables y fechas bloqueadas como fondo. Vista mensual, semanal y de lista, en hora de
 * México. Al navegar fuera del rango cargado actualiza `from`/`to` en la URL y el servidor trae los datos nuevos.
 * Cada evento lleva al detalle de su reserva bajo `bookingsPath` (`/admin/bookings` en la vista del administrador).
 */
export function AllyCalendar({
  items,
  windows,
  blockedDates,
  loadedFrom,
  loadedTo,
  initialDate,
  bookingsPath = '/bookings',
}: {
  items: readonly CalendarItem[];
  windows: ReadonlyArray<{
    readonly isoWeekday: number;
    readonly start: string;
    readonly end: string;
  }>;
  blockedDates: readonly string[];
  loadedFrom: string;
  loadedTo: string;
  initialDate: string;
  bookingsPath?: '/bookings' | '/admin/bookings';
}) {
  const t = useTranslations('panel.calendar');
  const locale = useLocale();
  const [pending, startTransition] = useTransition();
  const [, setRange] = useQueryStates(
    { from: tableParsers.from, to: tableParsers.to },
    { startTransition },
  );

  return (
    <div
      className={cn('panel-calendar transition-opacity', pending && 'opacity-60')}
      aria-busy={pending}
    >
      <FullCalendar
        plugins={[dayGridPlugin, timeGridPlugin, listPlugin, classicTheme]}
        locale={locale === 'es' ? esLocale : 'en'}
        timeZone={OPERATING_TIME_ZONE}
        initialView="dayGridMonth"
        initialDate={initialDate}
        firstDay={1}
        height="auto"
        nowIndicator
        dayMaxEvents={3}
        headerToolbar={{
          start: 'prev,next today',
          center: 'title',
          end: 'dayGridMonth,timeGridWeek,listMonth',
        }}
        // El botón dice «Hoy» y su nombre accesible era «Este mes»: debe contener lo que se ve (WCAG 2.5.3).
        todayHint={t('todayHint')}
        businessHours={windows.map((w) => ({
          daysOfWeek: [w.isoWeekday % 7],
          startTime: w.start,
          endTime: w.end,
        }))}
        events={[
          ...items.map((item) => ({
            id: item.id,
            title: `${item.title}`,
            start: item.start,
            end: item.end,
            url: `/${locale}${bookingsPath}/${item.folio}`,
            className: `cc-event cc-event-${item.status}`,
          })),
          ...blockedDates.map((date) => ({
            id: `blocked-${date}`,
            title: t('blocked'),
            start: date,
            allDay: true,
            display: 'background',
            className: 'cc-blocked',
          })),
        ]}
        datesSet={(info) => {
          const start = iso(info.start);
          const end = iso(shift(info.end, -1));
          if (start < loadedFrom || end > loadedTo) {
            void setRange({
              from: iso(shift(info.start, -LOAD_PADDING_DAYS)),
              to: iso(shift(info.end, LOAD_PADDING_DAYS)),
            });
          }
        }}
      />
    </div>
  );
}
