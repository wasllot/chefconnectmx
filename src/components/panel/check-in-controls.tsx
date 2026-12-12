import { Car, CircleCheck, Flag, Play, UserCheck, type LucideIcon } from 'lucide-react';
import { getTranslations } from 'next-intl/server';
import type { AllyBookingItem } from '@/application/read-models/panels';
import { cn } from '@/components/ui/cn';
import { checkInPlan, type CheckInStep } from '@/domain/booking/operations';
import type { BusinessRules } from '@/domain/rules/business-rules';
import type { Locale } from '@/domain/shared/types';
import { checkInAction } from '@/web/actions/panel';
import { SubmitButton } from './forms/action-dialog';
import { dateTime, timeOnly } from './format';

const ICONS: Readonly<Record<CheckInStep, LucideIcon>> = {
  attendance: UserCheck,
  on_the_way: Car,
  started: Play,
  finished: Flag,
};

/**
 * Check-in del aliado el día del evento (A-04): «Confirmar asistencia» (opcional, la pide el recordatorio de 24 h) y
 * «Voy en camino» → «Inicié» → «Terminé», en orden y cerca de la hora del evento. Muestra la hora de cada paso marcado y
 * habilita solo el siguiente cuando su ventana está abierta; la API vuelve a validar orden, ventana y permiso.
 *
 * `readOnly` (vista del administrador sobre el panel del aliado): solo el estado de cada paso, sin botones, y si la asistencia
 * aún puede confirmarse, el aviso de que falta.
 */
export async function CheckInControls({
  item,
  locale,
  now,
  rules,
  returnTo,
  readOnly = false,
}: {
  item: AllyBookingItem;
  locale: Locale;
  now: Date;
  rules: BusinessRules['operations'];
  returnTo: '/ally/requests' | '/ally/today';
  readOnly?: boolean;
}) {
  const t = await getTranslations('panel.checkin');
  const plan = checkInPlan({
    status: item.status,
    startsAt: item.startsAt,
    endsAt: item.endsAt,
    checkIn: item,
    now,
    rules,
  });
  const action = (step: CheckInStep) =>
    checkInAction.bind(null, locale, item.bookingId, step, returnTo);
  const doneCount = plan.steps.filter((step) => step.status === 'done').length;
  const nextState = plan.steps.find((step) => step.step === plan.next);

  return (
    <div className="flex w-full flex-col gap-3" aria-label={t('title')} role="group">
      <ol className="flex flex-wrap items-center gap-x-4 gap-y-1.5 text-xs">
        {plan.attendance.status === 'done' && plan.attendance.at && (
          <li className="inline-flex items-center gap-1.5 font-medium text-success">
            <UserCheck className="size-3.5" aria-hidden="true" />
            {t('done.attendance', { time: dateTime(plan.attendance.at, locale) })}
          </li>
        )}
        {plan.steps.map((step) => {
          const Icon = step.status === 'done' ? CircleCheck : ICONS[step.step];
          return (
            <li
              key={step.step}
              className={cn(
                'inline-flex items-center gap-1.5',
                step.status === 'done' ? 'font-medium text-success' : 'text-stone',
              )}
            >
              <Icon className="size-3.5" aria-hidden="true" />
              {step.status === 'done' && step.at
                ? t(`done.${step.step}`, { time: timeOnly(step.at, locale) })
                : t(`steps.${step.step}`)}
            </li>
          );
        })}
        {readOnly && plan.attendance.status === 'open' && (
          <li
            className={cn(
              'inline-flex items-center gap-1.5 font-medium',
              // Resalta solo desde el recordatorio que la pide (24 h); antes es normal que falte.
              item.startsAt.getTime() - now.getTime() <= rules.attendanceReminderHours * 3_600_000
                ? 'text-warning'
                : 'text-stone',
            )}
          >
            <UserCheck className="size-3.5" aria-hidden="true" />
            {t('attendancePending')}
          </li>
        )}
        <li className="sr-only">{t('progress', { done: doneCount })}</li>
      </ol>

      {/* Botones del siguiente paso y sus avisos: solo para el propio aliado. */}
      {!readOnly && (
        <>
          <div className="flex flex-wrap items-center gap-2">
            {plan.attendance.status === 'open' && (
              <form action={action('attendance')}>
                <SubmitButton
                  label={t('steps.attendance')}
                  variant="secondary"
                  size="sm"
                  icon={<UserCheck aria-hidden="true" />}
                />
              </form>
            )}
            {plan.next && nextState?.status === 'open' && (
              <form action={action(plan.next)}>
                <SubmitButton
                  label={t(`steps.${plan.next}`)}
                  variant="primary"
                  size="sm"
                  icon={(() => {
                    const Icon = ICONS[plan.next];
                    return <Icon aria-hidden="true" />;
                  })()}
                />
              </form>
            )}
            {plan.next && nextState?.status === 'not_yet' && nextState.opensAt && (
              <span className="text-xs text-stone">
                {t(`steps.${plan.next}`)} ·{' '}
                {t('opensAt', { time: dateTime(nextState.opensAt, locale) })}
              </span>
            )}
            {plan.next === null && doneCount < 3 && (
              <span className="text-xs text-stone">{t('closed')}</span>
            )}
          </div>
          {plan.attendance.status === 'open' && (
            <p className="text-xs text-stone">{t('attendanceHint')}</p>
          )}
          {plan.next === 'on_the_way' && nextState?.status === 'open' && (
            <p className="text-xs text-stone">{t('onTheWayHint')}</p>
          )}
        </>
      )}
    </div>
  );
}
