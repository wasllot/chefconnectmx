'use client';

import { useLocale } from 'next-intl';
import { useId } from 'react';
import {
  Area,
  AreaChart,
  CartesianGrid,
  ResponsiveContainer,
  Tooltip,
  XAxis,
  YAxis,
} from 'recharts';
import type { Locale } from '@/domain/shared/types';
import { compactMoney, integer, money, monthLabel, shortLocalDate } from '../format';

export interface TrendPoint {
  readonly bucket: string;
  readonly value: number;
}

/** Colores de la serie: dorado de texto sobre claro para la línea (5.45:1 sobre blanco) y relleno dorado tenue. */
const STROKE = '#82652e';
const FILL = '#b28d42';
const GRID = '#ede6d8';
const AXIS = '#5c564c';

/**
 * Serie temporal de una sola medida (área con línea de 2 px): sin leyenda (el título la nombra), cuadrícula
 * discreta, cursor vertical y globo al pasar el puntero (Recharts). Debajo hay una tabla equivalente para lectores de
 * pantalla; el SVG se oculta para no duplicar y por eso no recibe el foco (`accessibilityLayer={false}`): un elemento
 * oculto con `aria-hidden` no puede ser enfocable (axe: aria-hidden-focus).
 */
export function TrendChart({
  points,
  kind,
  granularity,
  label,
  height = 260,
}: {
  points: readonly TrendPoint[];
  kind: 'money' | 'count';
  granularity: 'day' | 'week' | 'month';
  label: string;
  height?: number;
}) {
  const locale = useLocale() as Locale;
  const gradient = useId().replace(/:/g, '');
  const tick = (bucket: string) =>
    granularity === 'month' ? monthLabel(bucket, locale) : shortLocalDate(bucket, locale);
  const value = (v: number) => (kind === 'money' ? money(v, locale) : integer(v, locale));
  const axisValue = (v: number) =>
    kind === 'money' ? compactMoney(v, locale) : integer(v, locale);
  const data = points.map((point) => ({ ...point }));

  return (
    <figure className="panel-chart">
      <div aria-hidden="true" style={{ height }}>
        <ResponsiveContainer width="100%" height="100%">
          <AreaChart
            data={data}
            margin={{ top: 8, right: 8, bottom: 0, left: 0 }}
            accessibilityLayer={false}
          >
            <defs>
              <linearGradient id={gradient} x1="0" y1="0" x2="0" y2="1">
                <stop offset="0%" stopColor={FILL} stopOpacity={0.28} />
                <stop offset="100%" stopColor={FILL} stopOpacity={0.02} />
              </linearGradient>
            </defs>
            <CartesianGrid stroke={GRID} strokeDasharray="0" vertical={false} />
            <XAxis
              dataKey="bucket"
              tickFormatter={tick}
              tick={{ fill: AXIS, fontSize: 12 }}
              tickLine={false}
              axisLine={{ stroke: GRID }}
              minTickGap={24}
            />
            <YAxis
              tickFormatter={axisValue}
              tick={{ fill: AXIS, fontSize: 12 }}
              tickLine={false}
              axisLine={false}
              width={kind === 'money' ? 64 : 40}
              allowDecimals={false}
            />
            <Tooltip
              cursor={{ stroke: STROKE, strokeWidth: 1, strokeDasharray: '3 3' }}
              content={(props) => (
                <ChartTooltip
                  active={props.active}
                  payload={props.payload}
                  label={props.label}
                  format={value}
                  title={tick}
                />
              )}
            />
            <Area
              type="monotone"
              dataKey="value"
              stroke={STROKE}
              strokeWidth={2}
              fill={`url(#${gradient})`}
              activeDot={{ r: 5, fill: STROKE, stroke: '#ffffff', strokeWidth: 2 }}
              dot={false}
              isAnimationActive={false}
            />
          </AreaChart>
        </ResponsiveContainer>
      </div>
      <table className="sr-only">
        <caption>{label}</caption>
        <tbody>
          {points.map((point) => (
            <tr key={point.bucket}>
              <th scope="row">{tick(point.bucket)}</th>
              <td>{value(point.value)}</td>
            </tr>
          ))}
        </tbody>
      </table>
    </figure>
  );
}

function ChartTooltip({
  active,
  payload,
  label,
  format,
  title,
}: {
  active?: boolean | undefined;
  payload?: ReadonlyArray<{ readonly value?: unknown }> | undefined;
  label?: unknown;
  format: (value: number) => string;
  title: (bucket: string) => string;
}) {
  if (!active || !payload?.length) return null;
  const point = payload[0];
  return (
    <div className="rounded-lg bg-night px-3 py-2 text-xs text-cream shadow-lg">
      <p className="text-cream/70">{title(String(label))}</p>
      <p className="mt-0.5 text-sm font-semibold tabular-nums">
        {format(Number(point?.value ?? 0))}
      </p>
    </div>
  );
}
