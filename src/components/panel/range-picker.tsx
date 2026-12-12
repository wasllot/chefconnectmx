'use client';

import { CalendarRange } from 'lucide-react';
import { useTranslations } from 'next-intl';
import { useQueryStates } from 'nuqs';
import { useTransition } from 'react';
import { Button } from '@/components/ui/button';
import { cn } from '@/components/ui/cn';
import { Input, Label } from '@/components/ui/field';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { tableParsers } from './data-table/url-state';
import { addLocalDays } from './format';

const PRESETS = [7, 30, 90, 365] as const;

/**
 * Periodo de un tablero en la URL (`from`/`to`, fechas locales de México): atajos de 7, 30, 90 y 365 días que
 * terminan hoy, o un rango a la medida. `today` lo da el servidor para no depender del reloj del navegador.
 */
export function RangePicker({
  today,
  from,
  to,
  label,
}: {
  today: string;
  from: string;
  to: string;
  label: string;
}) {
  const t = useTranslations('panel.range');
  const [pending, startTransition] = useTransition();
  const [, setState] = useQueryStates(
    { from: tableParsers.from, to: tableParsers.to },
    { startTransition },
  );
  const activePreset = PRESETS.find(
    (days) => to === today && from === addLocalDays(today, -(days - 1)),
  );

  return (
    <div className={cn('flex flex-wrap items-center gap-2', pending && 'opacity-60')}>
      <div
        role="group"
        aria-label={label}
        className="flex rounded-lg border border-line bg-white p-0.5"
      >
        {PRESETS.map((days) => (
          <button
            key={days}
            type="button"
            aria-pressed={activePreset === days}
            onClick={() => void setState({ from: addLocalDays(today, -(days - 1)), to: today })}
            className={cn(
              'min-h-8 rounded-md px-2.5 text-xs font-semibold transition-colors',
              activePreset === days ? 'bg-night text-cream' : 'text-stone hover:text-ink',
            )}
          >
            {t(`preset.${days}`)}
          </button>
        ))}
      </div>
      <Popover>
        <PopoverTrigger asChild>
          <Button size="sm" variant={activePreset ? 'secondary' : 'dark'}>
            <CalendarRange aria-hidden="true" />
            {activePreset ? t('custom') : `${from} → ${to}`}
          </Button>
        </PopoverTrigger>
        <PopoverContent>
          <form
            className="space-y-3"
            onSubmit={(event) => {
              event.preventDefault();
              const data = new FormData(event.currentTarget);
              const nextFrom = String(data.get('from') ?? '');
              const nextTo = String(data.get('to') ?? '');
              if (nextFrom && nextTo && nextFrom <= nextTo)
                void setState({ from: nextFrom, to: nextTo });
            }}
          >
            <div>
              <Label htmlFor="range-from">{t('from')}</Label>
              <Input
                id="range-from"
                name="from"
                type="date"
                defaultValue={from}
                max={today}
                required
              />
            </div>
            <div>
              <Label htmlFor="range-to">{t('to')}</Label>
              <Input id="range-to" name="to" type="date" defaultValue={to} max={today} required />
            </div>
            <Button type="submit" variant="primary" size="sm" className="w-full">
              {t('apply')}
            </Button>
          </form>
        </PopoverContent>
      </Popover>
    </div>
  );
}
