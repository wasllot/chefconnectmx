import {
  Car,
  CircleDashed,
  CreditCard,
  Flag,
  Play,
  ShieldAlert,
  UserCheck,
  type LucideIcon,
} from 'lucide-react';
import { getTranslations } from 'next-intl/server';
import { dateTime } from '@/components/panel/format';
import { Timeline, type TimelineEntry } from '@/components/panel/timeline';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { ui } from '@/components/ui';
import type { BookingProps } from '@/domain/booking/booking';
import { hasAllergies } from '@/domain/booking/operations';
import type { Locale } from '@/domain/shared/types';

type Step = 'paid' | 'attendance' | 'on_the_way' | 'started' | 'finished';

const STEPS: ReadonlyArray<{
  readonly key: Step;
  readonly icon: LucideIcon;
  readonly at: (p: BookingProps) => Date | null;
}> = [
  { key: 'paid', icon: CreditCard, at: (p) => p.paidAt },
  { key: 'attendance', icon: UserCheck, at: (p) => p.attendanceConfirmedAt },
  { key: 'on_the_way', icon: Car, at: (p) => p.onTheWayAt },
  { key: 'started', icon: Play, at: (p) => p.startedAt },
  { key: 'finished', icon: Flag, at: (p) => p.finishedAt },
];

/**
 * Operación del evento en el detalle de una reserva (F5): las alergias declaradas (gravedad, alérgenos, texto libre y si
 * el aliado confirmó que puede atenderlas, P-05) y la línea de tiempo del check-in del aliado (pagada → asistencia
 * confirmada → en camino → inició → terminó, A-04). `site` para la página del comensal y `panel` para administración.
 *
 * Quien ve: el aliado solo ve el texto libre si el comensal dio el consentimiento de datos de salud (RF-08); los
 * alérgenos siempre lo exigen.
 */
export async function BookingOperationsCard({
  props: p,
  locale,
  variant,
  viewer,
}: {
  props: BookingProps;
  locale: Locale;
  variant: 'site' | 'panel';
  viewer: 'diner' | 'ally' | 'admin';
}) {
  const t = await getTranslations('bookingOps');
  const allergic = hasAllergies(p);
  const restrictions =
    p.dietaryRestrictions && (viewer !== 'ally' || p.sensitiveDataConsentAt !== null)
      ? p.dietaryRestrictions
      : null;
  const paid = p.paidAt !== null;
  if (!allergic && !restrictions && !paid) return null;
  const severe = p.allergySeverity === 'severe';

  const allergies = (
    <div className="space-y-2 text-sm">
      <p className="flex items-center gap-1.5 font-semibold text-ink">
        <ShieldAlert
          className={severe ? 'size-4 text-danger' : 'size-4 text-warning'}
          aria-hidden="true"
        />
        {t('detail.allergies')}
        {allergic && (
          <Badge tone={severe ? 'danger' : 'warning'}>{t(`severity.${p.allergySeverity}`)}</Badge>
        )}
      </p>
      {allergic ? (
        <ul className="flex flex-wrap gap-1.5" aria-label={t('detail.allergies')}>
          {p.allergens.map((allergen) => (
            <li key={allergen}>
              <Badge tone="neutral">{t(`allergens.${allergen}`)}</Badge>
            </li>
          ))}
        </ul>
      ) : (
        <p className="text-stone">{t('detail.noAllergies')}</p>
      )}
      {restrictions && (
        <p className="text-ink">
          <span className="font-semibold">{t('detail.restrictions')}: </span>
          {restrictions}
        </p>
      )}
      {allergic && (
        <p className={p.allergiesConfirmedAt ? 'text-success' : 'text-stone'}>
          {p.allergiesConfirmedAt
            ? t('detail.confirmedByAlly', { date: dateTime(p.allergiesConfirmedAt, locale) })
            : t('detail.pendingConfirmation')}
        </p>
      )}
    </div>
  );

  const entries: TimelineEntry[] = STEPS.map((step) => {
    const at = step.at(p);
    return {
      id: step.key,
      when: at ? dateTime(at, locale) : t('detail.pending'),
      dateTime: at ? at.toISOString() : '',
      icon: at ? step.icon : CircleDashed,
      tone: at
        ? step.key === 'finished'
          ? 'success'
          : step.key === 'paid'
            ? 'gold'
            : 'info'
        : 'neutral',
      title: t(`detail.steps.${step.key}`),
    };
  });

  if (variant === 'panel') {
    return (
      <Card>
        <CardHeader>
          <div>
            <CardTitle>{t('detail.title')}</CardTitle>
            <CardDescription>{t('detail.timelineDescription')}</CardDescription>
          </div>
        </CardHeader>
        <CardContent className="space-y-5">
          {(allergic || restrictions) && allergies}
          {paid && <Timeline entries={entries} label={t('detail.timeline')} />}
        </CardContent>
      </Card>
    );
  }

  return (
    <section className={`${ui.card} mt-6 space-y-5`} aria-labelledby="booking-operations-title">
      <h2 id="booking-operations-title" className="font-display text-xl font-semibold">
        {t('detail.title')}
      </h2>
      {(allergic || restrictions) && allergies}
      {paid && (
        <div>
          <h3 className="mb-3 text-sm font-semibold text-ink">{t('detail.timeline')}</h3>
          <ol className="space-y-2 text-sm" aria-label={t('detail.timeline')}>
            {STEPS.map((step) => {
              const at = step.at(p);
              const Icon = at ? step.icon : CircleDashed;
              return (
                <li key={step.key} className="flex items-center gap-3">
                  <Icon
                    className={at ? 'size-4 text-success' : 'size-4 text-stone/60'}
                    aria-hidden="true"
                  />
                  <span className={at ? 'font-medium text-ink' : 'text-stone'}>
                    {t(`detail.steps.${step.key}`)}
                  </span>
                  <span className="ml-auto text-xs text-stone tabular-nums">
                    {at ? (
                      <time dateTime={at.toISOString()}>{dateTime(at, locale)}</time>
                    ) : (
                      t('detail.pending')
                    )}
                  </span>
                </li>
              );
            })}
          </ol>
        </div>
      )}
    </section>
  );
}
