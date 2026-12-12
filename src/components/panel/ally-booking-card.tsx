import {
  Check,
  MapPin,
  NotebookPen,
  ShieldAlert,
  TriangleAlert,
  Users,
  UtensilsCrossed,
} from 'lucide-react';
import { getTranslations } from 'next-intl/server';
import type { AllyBookingItem } from '@/application/read-models/panels';
import { Badge } from '@/components/ui/badge';
import { cn } from '@/components/ui/cn';
import { hasAllergies } from '@/domain/booking/operations';
import { pickLocalized, type Locale } from '@/domain/shared/types';
import { Link } from '@/i18n/navigation';
import { getContainer } from '@/infrastructure/container';
import { acceptRequestFromPanelAction, rejectRequestWithReasonAction } from '@/web/actions/panel';
import { CheckInControls } from './check-in-controls';
import { Countdown } from './countdown';
import { dateOnly, dateTime, dayParts, money, timeOnly } from './format';
import { SubmitButton } from './forms/action-dialog';
import { RejectRequestForm, type RejectTemplate } from './forms/reject-request-form';
import { BookingStatusPill } from './status-pill';

/**
 * Tarjeta de una reserva en el panel del aliado. En modo `request` muestra todo lo necesario para decidir (fecha,
 * lugar, invitados, lo que recibirá, alergias y restricciones con consentimiento, platillos elegidos y notas) con la
 * cuenta regresiva del plazo y los botones de aceptar (con confirmación expresa si hay alergias, P-05) o rechazar con
 * motivo y plantilla (A-02); en `payment` el plazo de pago y en `upcoming` el check-in del día del evento (A-04).
 *
 * `readOnly` (el administrador viendo el panel de un aliado): la misma información sin aceptar, rechazar ni check-in; el folio
 * lleva a `bookingHref` (el detalle de la reserva en administración).
 */
export async function AllyBookingCard({
  item,
  locale,
  now,
  mode,
  returnTo = '/ally/requests',
  templates = [],
  readOnly = false,
  bookingHref = `/bookings/${item.folio}`,
}: {
  item: AllyBookingItem;
  locale: Locale;
  now: Date;
  mode: 'request' | 'payment' | 'upcoming';
  returnTo?: '/ally/requests' | '/ally/today';
  /** Plantillas de mensaje del aliado para el diálogo de rechazo. */
  templates?: readonly RejectTemplate[];
  readOnly?: boolean;
  bookingHref?: string;
}) {
  const t = await getTranslations('panel.allyRequests');
  const legacy = await getTranslations('allyRequests');
  const ops = await getTranslations('bookingOps');
  const { rules } = await getContainer();
  const packageName = pickLocalized(item.packageName, locale);
  const deadline = mode === 'request' ? item.acceptanceDeadline : item.paymentDeadline;
  const parts = dayParts(item.startsAt, locale);
  const allergic = hasAllergies(item);
  const severe = item.allergySeverity === 'severe';

  return (
    <article
      className={cn(
        'rounded-2xl border bg-white transition-shadow hover:shadow-md',
        mode === 'request' ? 'border-line' : 'border-line/80',
      )}
    >
      <div className="flex flex-wrap items-start gap-4 p-5">
        <div
          aria-hidden="true"
          className="tone-dark flex w-16 shrink-0 flex-col items-center rounded-xl bg-night px-2 py-2.5 text-center"
        >
          <span className="text-[0.6875rem] font-semibold tracking-wide text-brand-300 uppercase">
            {parts.weekday}
          </span>
          <span className="text-2xl leading-none font-semibold text-cream tabular-nums">
            {parts.day}
          </span>
          <span className="mt-0.5 text-[0.6875rem] text-cream/70">{parts.month}</span>
        </div>

        <div className="min-w-0 flex-1">
          <div className="flex flex-wrap items-center gap-2">
            <h3 className="text-base font-semibold text-ink">{packageName}</h3>
            {mode !== 'request' && <BookingStatusPill status={item.status} />}
            {allergic && (
              <Badge tone={severe ? 'danger' : 'warning'}>
                <ShieldAlert aria-hidden="true" />
                {severe ? t('severe') : t('allergies')}
              </Badge>
            )}
          </div>
          <p className="mt-0.5 text-sm text-stone">
            {dateOnly(item.startsAt, locale)} · {timeOnly(item.startsAt, locale)}–
            {timeOnly(item.endsAt, locale)}
          </p>
          <ul className="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-sm text-ink">
            <li className="inline-flex items-center gap-1.5">
              <Users className="size-4 text-stone" aria-hidden="true" />
              {legacy('guestsCount', { count: item.guests })}
            </li>
            <li className="inline-flex min-w-0 items-center gap-1.5">
              <MapPin className="size-4 shrink-0 text-stone" aria-hidden="true" />
              <span className={mode === 'request' ? '' : 'truncate'}>
                {`${item.address} (${item.zoneName})`}
              </span>
            </li>
          </ul>
          <p className="mt-2 text-sm">
            <span className="text-stone">{legacy('guest')}:</span>{' '}
            <span className="font-medium text-ink">{item.dinerName}</span>
          </p>
        </div>

        <div className="text-right">
          <p className="text-xs text-stone">{legacy('receive')}</p>
          <p className="text-xl font-semibold text-ink tabular-nums">
            {money(item.allyPayout, locale)}
          </p>
          <p className="text-xs text-stone">{t('ofTotal', { total: money(item.total, locale) })}</p>
        </div>
      </div>

      {(allergic || item.dietaryRestrictions) && (
        <div
          className={cn(
            'mx-5 mb-4 flex items-start gap-2 rounded-xl border px-3 py-2.5 text-sm text-ink',
            severe ? 'border-danger/30 bg-danger/5' : 'border-warning/25 bg-warning/5',
          )}
        >
          <TriangleAlert
            className={cn('mt-0.5 size-4 shrink-0', severe ? 'text-danger' : 'text-warning')}
            aria-hidden="true"
          />
          <div className="min-w-0 space-y-1.5">
            {allergic && (
              <p className="flex flex-wrap items-center gap-1.5">
                <span className="font-semibold">{t('allergies')}:</span>
                {item.allergens.map((allergen) => (
                  <Badge key={allergen} tone={severe ? 'danger' : 'warning'}>
                    {ops(`allergens.${allergen}`)}
                  </Badge>
                ))}
                <span className="text-xs font-semibold">
                  · {ops(`severity.${item.allergySeverity}`)}
                </span>
              </p>
            )}
            {item.dietaryRestrictions && (
              <p>
                <span className="font-semibold">
                  {allergic ? t('allergyDetail') : legacy('restrictions')}:
                </span>{' '}
                {item.dietaryRestrictions}
              </p>
            )}
            {allergic && item.allergiesConfirmedAt && (
              <p className="text-xs text-success">
                {t('allergiesConfirmed', { date: dateTime(item.allergiesConfirmedAt, locale) })}
              </p>
            )}
          </div>
        </div>
      )}

      {(item.dishes.length > 0 || item.notes) && (
        <dl className="mx-5 mb-4 grid gap-3 rounded-xl bg-cream/70 px-3 py-2.5 text-sm sm:grid-cols-2">
          {item.dishes.length > 0 && (
            <div>
              <dt className="flex items-center gap-1.5 text-xs font-semibold text-stone">
                <UtensilsCrossed className="size-3.5" aria-hidden="true" />
                {t('dishes')}
              </dt>
              <dd>
                <ul className="mt-1 space-y-0.5 text-ink">
                  {item.dishes.map((dish, index) => (
                    <li key={`${index}-${dish.dishName.es}`}>
                      <span className="text-stone">{pickLocalized(dish.courseName, locale)}:</span>{' '}
                      {pickLocalized(dish.dishName, locale)}
                    </li>
                  ))}
                </ul>
              </dd>
            </div>
          )}
          {item.notes && (
            <div>
              <dt className="flex items-center gap-1.5 text-xs font-semibold text-stone">
                <NotebookPen className="size-3.5" aria-hidden="true" />
                {t('notes')}
              </dt>
              <dd className="mt-1 whitespace-pre-line text-ink">{item.notes}</dd>
            </div>
          )}
        </dl>
      )}

      <div className="flex flex-wrap items-center gap-3 border-t border-line px-5 py-3.5">
        {deadline && mode !== 'upcoming' && (
          <span className="flex flex-wrap items-center gap-2 text-sm text-stone">
            {mode === 'request' ? t('answerWithin') : t('payWithin')}
            <Countdown
              deadline={deadline.toISOString()}
              now={now.toISOString()}
              label={mode === 'request' ? t('answerWithin') : t('payWithin')}
            />
          </span>
        )}
        {mode === 'upcoming' && (
          <div className="min-w-0 flex-1">
            <CheckInControls
              item={item}
              locale={locale}
              now={now}
              rules={rules.operations}
              returnTo={returnTo}
              readOnly={readOnly}
            />
          </div>
        )}
        <div className="ml-auto flex flex-wrap items-center gap-2">
          {mode === 'request' && !readOnly ? (
            <>
              <RejectRequestForm
                summary={`${packageName} · ${dateOnly(item.startsAt, locale)}`}
                action={rejectRequestWithReasonAction.bind(null, locale, item.bookingId, returnTo)}
                templates={templates}
                dinerLocale={item.dinerLocale}
              />
              <form
                action={acceptRequestFromPanelAction.bind(null, locale, item.bookingId, returnTo)}
                className="flex flex-wrap items-center gap-3"
              >
                {allergic && (
                  <label className="flex max-w-xs cursor-pointer items-start gap-2 text-xs font-medium text-ink">
                    <input
                      type="checkbox"
                      name="allergiesConfirmed"
                      required
                      aria-describedby={`allergies-hint-${item.bookingId}`}
                      className="mt-0.5 size-4 shrink-0 accent-brand-700"
                    />
                    <span>
                      {t('confirmAllergies')}
                      <span
                        id={`allergies-hint-${item.bookingId}`}
                        className="block font-normal text-stone"
                      >
                        {t('confirmAllergiesHint')}
                      </span>
                    </span>
                  </label>
                )}
                <SubmitButton label={legacy('accept')} icon={<Check aria-hidden="true" />} />
              </form>
            </>
          ) : (
            <Link
              href={bookingHref}
              className="text-sm font-semibold text-brand-700 hover:underline"
            >
              {item.folio} →
            </Link>
          )}
        </div>
      </div>
    </article>
  );
}
