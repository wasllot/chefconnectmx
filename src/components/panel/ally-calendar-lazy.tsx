'use client';

import dynamic from 'next/dynamic';
import { Skeleton } from '@/components/ui/skeleton';

/**
 * El calendario (FullCalendar, ~200 KB) se carga solo en el navegador y solo en esta pantalla: no se dibuja en el
 * servidor (depende del DOM) y mientras llega se muestra un esqueleto del mismo alto.
 */
export const AllyCalendarLazy = dynamic(
  () => import('./ally-calendar').then((module) => module.AllyCalendar),
  {
    ssr: false,
    loading: () => <Skeleton className="h-[640px] w-full rounded-xl" />,
  },
);
