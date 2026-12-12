'use client';

import { Plus, Trash2 } from 'lucide-react';
import { useTranslations } from 'next-intl';
import { useState } from 'react';
import { Button } from './ui/button';
import { Input, Label, NativeSelect } from './ui/field';

export interface WindowRow {
  readonly day: number;
  readonly start: string;
  readonly end: string;
}

const DAYS = [1, 2, 3, 4, 5, 6, 7] as const;

/** Editor del horario semanal: una fila por ventana (día, desde, hasta). Los campos viajan como arreglos del formulario. */
export function AvailabilityEditor({ initial }: { initial: readonly WindowRow[] }) {
  const t = useTranslations('studio.availability');
  const [rows, setRows] = useState<WindowRow[]>(
    initial.length > 0 ? [...initial] : [{ day: 5, start: '17:00', end: '23:00' }],
  );
  const update = (index: number, changes: Partial<WindowRow>) =>
    setRows((current) => current.map((row, i) => (i === index ? { ...row, ...changes } : row)));

  return (
    <div className="space-y-3">
      <ul className="space-y-2">
        {rows.map((row, index) => (
          <li
            key={index}
            className="grid grid-cols-[minmax(8rem,1fr)_minmax(6.5rem,8rem)_minmax(6.5rem,8rem)_auto] items-end gap-2 rounded-xl border border-line bg-cream/40 p-2.5 max-sm:grid-cols-2"
          >
            <div className="max-sm:col-span-2">
              <Label htmlFor={`day-${index}`} className="sr-only">
                {t('weekdays.1')}
              </Label>
              <NativeSelect
                id={`day-${index}`}
                name="day"
                value={row.day}
                onChange={(e) => update(index, { day: Number(e.target.value) })}
              >
                {DAYS.map((day) => (
                  <option key={day} value={day}>
                    {t(`weekdays.${day}`)}
                  </option>
                ))}
              </NativeSelect>
            </div>
            <div>
              <Label htmlFor={`start-${index}`} className="text-xs text-stone">
                {t('start')}
              </Label>
              <Input
                id={`start-${index}`}
                name="start"
                type="time"
                value={row.start}
                onChange={(e) => update(index, { start: e.target.value })}
                required
              />
            </div>
            <div>
              <Label htmlFor={`end-${index}`} className="text-xs text-stone">
                {t('end')}
              </Label>
              <Input
                id={`end-${index}`}
                name="end"
                type="time"
                value={row.end === '24:00' ? '00:00' : row.end}
                onChange={(e) => update(index, { end: e.target.value })}
                required
              />
            </div>
            {rows.length > 1 ? (
              <Button
                type="button"
                variant="ghost"
                size="icon"
                aria-label={`${t('remove')} · ${t(`weekdays.${row.day as (typeof DAYS)[number]}`)}`}
                onClick={() => setRows((current) => current.filter((_, i) => i !== index))}
                className="text-danger hover:bg-danger/5"
              >
                <Trash2 aria-hidden="true" />
              </Button>
            ) : (
              <span aria-hidden="true" className="size-10" />
            )}
          </li>
        ))}
      </ul>
      <Button
        type="button"
        variant="secondary"
        onClick={() => setRows((current) => [...current, { day: 6, start: '12:00', end: '23:00' }])}
      >
        <Plus aria-hidden="true" />
        {t('addWindow')}
      </Button>
    </div>
  );
}
