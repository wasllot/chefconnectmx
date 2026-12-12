'use client';

import { useLocale, useTranslations } from 'next-intl';
import { useActionState, useMemo, useState } from 'react';
import { AvailabilityCalendar, WEEKDAY_KEYS } from '@/components/booking/availability-calendar';
import {
  reviveFormAvailability,
  type FormAvailability,
} from '@/components/booking/availability-data';
import { keepFieldsOnSubmit } from '@/components/keep-fields-on-submit';
import {
  ALLERGENS,
  dayStatus,
  normalizeAllergens,
  startTimesFor,
  type Allergen,
  type AllergySeverity,
  type AllyAvailability,
} from '@/domain/booking/operations';
import { Money } from '@/domain/shared/money';
import { pricePerPersonFor } from '@/domain/pricing/price-tier';
import type { Locale } from '@/domain/shared/types';
import { Link } from '@/i18n/navigation';
import { submitBookingAction, type BookingFormContext } from '@/web/actions/booking';
import { Alert } from './alert';
import { InclusionsSummary, type InclusionsData } from './site/package-inclusions';
import { ui } from './ui';

export interface BookingFormPackage {
  readonly id: string;
  readonly name: string;
  readonly minGuests: number;
  readonly maxGuests: number;
  readonly courses: ReadonlyArray<{
    readonly id: string;
    readonly name: string;
    readonly mode: 'all_included' | 'choose_n';
    readonly chooseCount: number | null;
    readonly dishes: ReadonlyArray<{ readonly id: string; readonly name: string }>;
  }>;
  /** Escalones en centavos (objetos planos: pasan del servidor al navegador). */
  readonly tiers: ReadonlyArray<{
    readonly min: number;
    readonly max: number;
    readonly pricePerPersonCents: number;
  }>;
  /** «Qué incluye / qué no» del paquete (P-01), para el resumen lateral. */
  readonly inclusions?: InclusionsData;
  /** Duración del servicio: decide qué horas de inicio caben en el horario del aliado. */
  readonly durationMinutes: number;
}

export interface BookingFormProps {
  readonly context: BookingFormContext;
  readonly allyName: string;
  readonly pkg: BookingFormPackage;
  readonly zones: ReadonlyArray<{ readonly id: string; readonly name: string }>;
  /** Primera fecha permitida (hora local, YYYY-MM-DD): hoy + 48 horas. */
  readonly minDate: string;
  readonly responseHours: number;
  /**
   * Disponibilidad pública del aliado (`GET /allies/{id}/availability`) para mostrar qué días y horas atiende. `null` si
   * no se pudo leer: entonces se piden fecha y hora libres y la API valida al enviar.
   */
  readonly availability?: FormAvailability | null;
  /** Datos de una solicitud anterior (rechazada o vencida) para no volver a capturarlos. */
  readonly defaults?: {
    readonly date: string;
    readonly time: string;
    readonly address: string;
    readonly guests: number;
    readonly zoneId: string | null;
    readonly restrictions: string;
    readonly health: boolean;
    readonly allergens?: readonly Allergen[];
    readonly allergySeverity?: AllergySeverity;
  };
}

/** «mié, jue, vie 12:00–24:00 · sáb 10:00–14:00»: el horario semanal agrupado por horas. */
function workingHours(
  availability: AllyAvailability,
  weekday: (isoWeekday: number) => string,
): string {
  const groups = new Map<string, number[]>();
  for (const window of [...availability.windows].sort((a, b) => a.isoWeekday - b.isoWeekday)) {
    const hours = `${window.start}–${window.end}`;
    groups.set(hours, [...(groups.get(hours) ?? []), window.isoWeekday]);
  }
  return [...groups.entries()]
    .map(([hours, days]) => `${[...new Set(days)].map(weekday).join(', ')} ${hours}`)
    .join(' · ');
}

export function BookingForm({
  context,
  allyName,
  pkg,
  zones,
  minDate,
  responseHours,
  availability,
  defaults,
}: BookingFormProps) {
  const t = useTranslations('booking');
  const ops = useTranslations('bookingOps');
  const errors = useTranslations('errors');
  const locale = useLocale() as Locale;
  const [state, formAction, pending] = useActionState(
    submitBookingAction.bind(null, context),
    undefined,
  );

  const [guests, setGuests] = useState(
    Math.min(pkg.maxGuests, Math.max(pkg.minGuests, defaults?.guests ?? 2)),
  );
  const [health, setHealth] = useState(defaults?.health ?? false);
  const [invoice, setInvoice] = useState(false);
  // Campos controlados: sobreviven a un error del servidor (ver `keepFieldsOnSubmit`) y alimentan el calendario.
  const [date, setDate] = useState(defaults?.date ?? '');
  const [time, setTime] = useState(defaults?.time ?? (availability ? '' : '19:00'));
  const [allergens, setAllergens] = useState<readonly Allergen[]>(defaults?.allergens ?? []);
  const [severity, setSeverity] = useState<AllergySeverity>(defaults?.allergySeverity ?? 'none');
  const hasAllergens = allergens.length > 0;

  // Disponibilidad del aliado: días que atiende, bloqueados, semanas completas y horas de inicio que caben.
  const schedule = useMemo(
    () => (availability ? reviveFormAvailability(availability) : null),
    [availability],
  );
  const startTimes = useMemo(
    () => (schedule && date ? startTimesFor(schedule, date, pkg.durationMinutes) : []),
    [schedule, date, pkg.durationMinutes],
  );
  const chosenDay = schedule && date ? dayStatus(schedule, date, pkg.durationMinutes) : null;
  const toggleAllergen = (allergen: Allergen, checked: boolean) =>
    setAllergens((current) =>
      normalizeAllergens(
        checked ? [...current, allergen] : current.filter((value) => value !== allergen),
      ),
    );

  // Vista previa del total. El importe definitivo lo calcula y confirma el servidor al enviar.
  const quote = useMemo(() => {
    const tiers = pkg.tiers.map((tier) => ({
      minGuests: tier.min,
      maxGuests: tier.max,
      pricePerPerson: Money.fromCents(tier.pricePerPersonCents),
    }));
    const price = pricePerPersonFor(tiers, guests);
    return price.ok ? { pricePerPerson: price.value, total: price.value.times(guests) } : null;
  }, [pkg.tiers, guests]);

  return (
    <form
      action={formAction}
      onSubmit={keepFieldsOnSubmit(formAction)}
      className="grid gap-8 lg:grid-cols-[1fr_20rem]"
    >
      <input type="hidden" name="packageId" value={pkg.id} />

      <div className="space-y-6">
        {state?.errorCode && <Alert tone="error">{errors(state.errorCode)}</Alert>}

        <fieldset className={`${ui.card} space-y-4`}>
          <legend className="px-1 font-display text-lg font-semibold">{pkg.name}</legend>
          <div className="grid gap-4 sm:grid-cols-2">
            <div>
              <label htmlFor="date" className={ui.label}>
                {t('date')}
              </label>
              <input
                id="date"
                name="date"
                type="date"
                required
                min={minDate}
                max={schedule?.to}
                value={date}
                onChange={(event) => setDate(event.target.value)}
                className={ui.input}
              />
              <p className={ui.hint}>{t('minLead')}</p>
            </div>
            <div>
              <label htmlFor="time" className={ui.label}>
                {t('time')}
              </label>
              {schedule ? (
                <>
                  <select
                    id="time"
                    name="time"
                    required
                    disabled={!date}
                    value={startTimes.includes(time) ? time : ''}
                    onChange={(event) => setTime(event.target.value)}
                    aria-describedby="time-hint"
                    className={ui.input}
                  >
                    <option value="" disabled>
                      {date
                        ? ops('availability.timePlaceholder')
                        : ops('availability.chooseDateFirst')}
                    </option>
                    {startTimes.map((start) => (
                      <option key={start} value={start}>
                        {start}
                      </option>
                    ))}
                  </select>
                  <p id="time-hint" className={ui.hint}>
                    {ops('availability.timesHint', {
                      duration: Math.round((pkg.durationMinutes / 60) * 10) / 10,
                    })}
                  </p>
                </>
              ) : (
                <input
                  id="time"
                  name="time"
                  type="time"
                  required
                  step={900}
                  value={time}
                  onChange={(event) => setTime(event.target.value)}
                  className={ui.input}
                />
              )}
            </div>
            <div>
              <label htmlFor="guests" className={ui.label}>
                {t('guests')}
              </label>
              <input
                id="guests"
                name="guests"
                type="number"
                required
                min={pkg.minGuests}
                max={pkg.maxGuests}
                value={guests}
                onChange={(event) => setGuests(Number(event.target.value) || pkg.minGuests)}
                className={ui.input}
              />
              <p className={ui.hint}>
                {t('guestsHint', { min: pkg.minGuests, max: pkg.maxGuests })}
              </p>
            </div>
            <div>
              <label htmlFor="zoneId" className={ui.label}>
                {t('zone')}
              </label>
              <select
                id="zoneId"
                name="zoneId"
                required
                defaultValue={defaults?.zoneId ?? undefined}
                className={ui.input}
              >
                {zones.map((zone) => (
                  <option key={zone.id} value={zone.id}>
                    {zone.name}
                  </option>
                ))}
              </select>
            </div>
          </div>
          {schedule && (
            <div className="space-y-2">
              <p className="text-sm text-stone">
                {ops('availability.workingHours', {
                  ally: allyName,
                  hours: workingHours(schedule, (day) =>
                    ops(`availability.weekdays.${WEEKDAY_KEYS[day - 1] ?? '1'}`),
                  ),
                })}
              </p>
              <AvailabilityCalendar
                availability={schedule}
                durationMinutes={pkg.durationMinutes}
                value={date}
                onChange={setDate}
                allyName={allyName}
                locale={locale}
              />
              {date && chosenDay && chosenDay !== 'available' && (
                <Alert tone="warning">
                  {chosenDay === 'busy'
                    ? ops('availability.noTimes')
                    : ops('availability.notWorking', { ally: allyName })}
                </Alert>
              )}
              <p className={ui.hint}>{ops('availability.validatedOnSubmit')}</p>
            </div>
          )}
          <div>
            <label htmlFor="address" className={ui.label}>
              {t('address')}
            </label>
            <textarea
              id="address"
              name="address"
              required
              minLength={5}
              maxLength={300}
              rows={2}
              defaultValue={defaults?.address}
              className={ui.input}
            />
            <p className={ui.hint}>{t('addressHint')}</p>
          </div>
        </fieldset>

        <fieldset className={`${ui.card} space-y-5`}>
          <legend className="px-1 font-display text-lg font-semibold">{t('menu')}</legend>
          <p className="-mt-2 text-sm text-muted">{t('menuHint')}</p>
          {pkg.courses.map((course) => {
            const single = (course.chooseCount ?? 1) === 1;
            return (
              <div key={course.id}>
                <p className="text-sm font-semibold">
                  {course.name}{' '}
                  <span className="font-normal text-muted">
                    ·{' '}
                    {course.mode === 'all_included'
                      ? t('included')
                      : t('choose', { count: course.chooseCount ?? 1 })}
                  </span>
                </p>
                {course.mode === 'all_included' ? (
                  <p className="mt-1 text-sm text-muted">
                    {course.dishes.map((dish) => dish.name).join(' · ')}
                  </p>
                ) : (
                  <ul className="mt-2 space-y-1.5">
                    {course.dishes.map((dish) => (
                      <li key={dish.id}>
                        <label className="flex cursor-pointer items-center gap-2 text-sm">
                          <input
                            type={single ? 'radio' : 'checkbox'}
                            name={`course:${course.id}`}
                            value={dish.id}
                            required={single}
                            className="h-4 w-4 accent-brand-700"
                          />
                          {dish.name}
                        </label>
                      </li>
                    ))}
                  </ul>
                )}
              </div>
            );
          })}
        </fieldset>

        <fieldset className={`${ui.card} space-y-5`}>
          <legend className="px-1 font-display text-lg font-semibold">{ops('form.title')}</legend>
          <fieldset aria-describedby="allergens-hint">
            <legend className={ui.label}>{ops('form.allergensLegend')}</legend>
            <p id="allergens-hint" className="-mt-1 mb-3 text-xs leading-relaxed text-stone">
              {ops('form.allergensHint')}
            </p>
            <div className="grid grid-cols-2 gap-x-4 gap-y-2 sm:grid-cols-3">
              {ALLERGENS.map((allergen) => (
                <label key={allergen} className="flex cursor-pointer items-center gap-2 text-sm">
                  <input
                    type="checkbox"
                    name="allergens"
                    value={allergen}
                    checked={allergens.includes(allergen)}
                    onChange={(event) => toggleAllergen(allergen, event.target.checked)}
                    className="h-4 w-4 accent-brand-700"
                  />
                  {ops(`allergens.${allergen}`)}
                </label>
              ))}
            </div>
          </fieldset>
          {hasAllergens && (
            <fieldset aria-describedby="severity-hint">
              <legend className={ui.label}>{ops('form.severityLegend')}</legend>
              <div className="flex flex-wrap gap-3">
                {(['mild', 'severe'] as const).map((level) => (
                  <label
                    key={level}
                    className={`flex min-h-11 cursor-pointer items-center gap-2 rounded-md border px-3.5 text-sm ${
                      severity === level
                        ? level === 'severe'
                          ? 'border-danger/40 bg-danger/5 font-semibold text-danger'
                          : 'border-brand-700 bg-brand-50 font-semibold text-ink'
                        : 'border-ink/20 text-ink'
                    }`}
                  >
                    <input
                      type="radio"
                      name="allergySeverity"
                      value={level}
                      required
                      checked={severity === level}
                      onChange={() => setSeverity(level)}
                      className="h-4 w-4 accent-brand-700"
                    />
                    {ops(`severity.${level}`)}
                  </label>
                ))}
              </div>
              <p id="severity-hint" className={ui.hint}>
                {ops('form.severityHint')}
              </p>
            </fieldset>
          )}
          <div>
            <label htmlFor="restrictions" className={ui.label}>
              {ops('form.description')}
            </label>
            <textarea
              id="restrictions"
              name="restrictions"
              rows={2}
              maxLength={500}
              required={allergens.includes('other')}
              defaultValue={defaults?.restrictions}
              className={ui.input}
            />
            <p className={ui.hint}>
              {allergens.includes('other') ? ops('form.otherHint') : ops('form.descriptionHint')}
            </p>
          </div>
          <label className="flex cursor-pointer items-start gap-2 text-sm">
            <input
              type="checkbox"
              name="health"
              checked={health || hasAllergens}
              disabled={hasAllergens}
              onChange={(e) => setHealth(e.target.checked)}
              className="mt-0.5 h-4 w-4 accent-brand-700"
            />
            {t('health')}
          </label>
          {(health || hasAllergens) && (
            <label className="flex cursor-pointer items-start gap-2 rounded-lg bg-amber-50 p-3 text-sm text-amber-950">
              <input
                type="checkbox"
                name="healthConsent"
                required
                className="mt-0.5 h-4 w-4 accent-brand-700"
              />
              {t('healthConsent')}
            </label>
          )}
          <div>
            <label htmlFor="notes" className={ui.label}>
              {t('notes')}
            </label>
            <textarea id="notes" name="notes" rows={2} maxLength={1000} className={ui.input} />
          </div>
        </fieldset>

        <fieldset className={`${ui.card} space-y-4`}>
          <label className="flex cursor-pointer items-center gap-2 text-sm font-medium">
            <input
              type="checkbox"
              name="invoice"
              checked={invoice}
              onChange={(e) => setInvoice(e.target.checked)}
              className="h-4 w-4 accent-brand-700"
            />
            {t('invoice')}
          </label>
          {invoice && (
            <div className="grid gap-4 sm:grid-cols-2">
              {(
                [
                  ['invoiceRfc', 'invoiceRfc'],
                  ['invoiceName', 'invoiceName'],
                  ['invoicePostalCode', 'invoicePostalCode'],
                  ['invoiceRegime', 'invoiceRegime'],
                  ['invoiceCfdiUse', 'invoiceCfdiUse'],
                ] as const
              ).map(([name, label]) => (
                <div key={name}>
                  <label htmlFor={name} className={ui.label}>
                    {t(label)}
                  </label>
                  <input id={name} name={name} required className={ui.input} />
                </div>
              ))}
            </div>
          )}
        </fieldset>
      </div>

      <aside className="h-fit space-y-4 lg:sticky lg:top-24">
        <div className={ui.card}>
          <h2 className="font-display text-lg font-semibold">{t('summaryTitle')}</h2>
          <p className="mt-1 text-sm text-muted">{allyName}</p>
          <dl className="mt-4 space-y-2 text-sm">
            <div className="flex justify-between">
              <dt className="text-muted">{t('pricePerPerson')}</dt>
              <dd className="font-medium">{quote ? quote.pricePerPerson.format(locale) : '—'}</dd>
            </div>
            <div className="flex justify-between">
              <dt className="text-muted">{t('guests')}</dt>
              <dd className="font-medium">{guests}</dd>
            </div>
            <div className="flex justify-between border-t border-line pt-3 text-base">
              <dt className="font-semibold">{t('total')}</dt>
              <dd className="font-bold text-brand-800">
                {quote ? quote.total.format(locale) : '—'}
              </dd>
            </div>
          </dl>
          <p className={ui.hint}>{t('totalNote')}</p>
          {pkg.inclusions && <InclusionsSummary data={pkg.inclusions} />}
        </div>

        <label className="flex cursor-pointer items-start gap-2 text-sm">
          <input
            type="checkbox"
            name="terms"
            required
            className="mt-0.5 h-4 w-4 accent-brand-700"
          />
          <span>
            {t.rich('terms', {
              terms: (chunks) => (
                <Link
                  href="/legal/terms"
                  target="_blank"
                  className="font-medium text-brand-800 underline"
                >
                  {chunks}
                </Link>
              ),
              privacy: (chunks) => (
                <Link
                  href="/legal/privacy"
                  target="_blank"
                  className="font-medium text-brand-800 underline"
                >
                  {chunks}
                </Link>
              ),
            })}
          </span>
        </label>

        <button
          type="submit"
          disabled={pending || !quote}
          className={`${ui.buttonPrimary} ${ui.buttonLarge} w-full`}
        >
          {t('submit')}
        </button>
        <p className="text-xs text-muted">
          {t('subtitle', { ally: allyName, hours: responseHours })}
        </p>
      </aside>
    </form>
  );
}
