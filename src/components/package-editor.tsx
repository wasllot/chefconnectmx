'use client';

import { useLocale, useTranslations } from 'next-intl';
import { useActionState, useState } from 'react';
import { keepFieldsOnSubmit } from '@/components/keep-fields-on-submit';
import {
  PACKAGE_INCLUSION_ITEMS,
  standardInclusions,
  type PackageInclusionMap,
} from '@/domain/catalog/package-inclusions';
import type { Locale } from '@/domain/shared/types';
import { Link } from '@/i18n/navigation';
import { savePackageAction } from '@/web/actions/studio';
import { Alert } from './alert';
import { ui } from './ui';

type Localized = { es: string; en: string };
interface CourseDraft {
  name: Localized;
  mode: 'all_included' | 'choose_n';
  chooseCount: number | null;
  dishIds: string[];
}
interface TierDraft {
  minGuests: number;
  maxGuests: number;
  pricePesos: number;
}

export interface PackageEditorInitial {
  name: Localized;
  description: Localized;
  pairing: Localized;
  includedEquipment: Localized;
  durationMinutes: number;
  minGuests: number;
  maxGuests: number;
  courses: CourseDraft[];
  tiers: TierDraft[];
  /** «Qué incluye / qué no» (P-01): cada concepto de la lista cerrada, incluido o no. */
  inclusions: PackageInclusionMap;
  /** Nota libre sobre lo que incluye, por idioma. */
  inclusionsNote: Localized;
}

/** Paquete vacío; un paquete nuevo arranca con el reparto estándar de su tipo (la página lo ajusta). */
export const EMPTY_PACKAGE: PackageEditorInitial = {
  name: { es: '', en: '' },
  description: { es: '', en: '' },
  pairing: { es: '', en: '' },
  includedEquipment: { es: '', en: '' },
  durationMinutes: 180,
  minGuests: 2,
  maxGuests: 10,
  courses: [{ name: { es: '', en: '' }, mode: 'all_included', chooseCount: null, dishIds: [] }],
  tiers: [{ minGuests: 2, maxGuests: 10, pricePesos: 0 }],
  inclusions: standardInclusions('chef'),
  inclusionsNote: { es: '', en: '' },
};

/**
 * Editor de paquetes: nombre, tiempos del menú ("todo incluido" o "elige N"), platillos, escalones de precio y «qué incluye
 * / qué no» con su nota (P-01). Todo se manda como un JSON en el campo `payload`; el servidor valida con las reglas del
 * dominio.
 */
export function PackageEditor({
  packageId,
  initial,
  dishes,
  bookedNote,
  guideline,
}: {
  packageId: string | null;
  initial: PackageEditorInitial;
  dishes: ReadonlyArray<{ id: string; name: string; category: string }>;
  bookedNote: boolean;
  guideline: string | null;
}) {
  const t = useTranslations('studio.packages');
  const included = useTranslations('inclusions.included');
  const common = useTranslations('studio.common');
  const errors = useTranslations('errors');
  const locale = useLocale() as Locale;
  const [state, action, pending] = useActionState(
    savePackageAction.bind(null, locale, packageId),
    undefined,
  );

  const [draft, setDraft] = useState<PackageEditorInitial>(initial);
  const [retranslate, setRetranslate] = useState(false);
  const patch = (changes: Partial<PackageEditorInitial>) =>
    setDraft((current) => ({ ...current, ...changes }));
  const setText = (
    key: 'name' | 'description' | 'pairing' | 'includedEquipment' | 'inclusionsNote',
    lang: 'es' | 'en',
    value: string,
  ) => patch({ [key]: { ...draft[key], [lang]: value } });
  const updateCourse = (index: number, changes: Partial<CourseDraft>) =>
    patch({ courses: draft.courses.map((c, i) => (i === index ? { ...c, ...changes } : c)) });
  const updateTier = (index: number, changes: Partial<TierDraft>) =>
    patch({ tiers: draft.tiers.map((tier, i) => (i === index ? { ...tier, ...changes } : tier)) });

  const payload = JSON.stringify({ ...draft, retranslate });
  const textField = (
    key: 'name' | 'description' | 'pairing' | 'includedEquipment' | 'inclusionsNote',
    label: string,
    long = false,
  ) => (
    <div className="grid gap-3 md:grid-cols-2">
      {(['es', 'en'] as const).map((lang) => {
        const id = `${key}-${lang}`;
        const Tag = long ? 'textarea' : 'input';
        return (
          <div key={lang}>
            <label htmlFor={id} className={ui.label}>
              {label} · {common(lang)}
            </label>
            <Tag
              id={id}
              value={draft[key][lang]}
              onChange={(e) => setText(key, lang, e.target.value)}
              className={ui.input}
              {...(long ? { rows: 2 } : {})}
            />
          </div>
        );
      })}
    </div>
  );

  return (
    <form action={action} onSubmit={keepFieldsOnSubmit(action)} className="space-y-8">
      <input type="hidden" name="payload" value={payload} />
      {bookedNote && <Alert tone="warning">{t('bookedNote')}</Alert>}
      {state?.errorCode && <Alert tone="error">{errors(state.errorCode)}</Alert>}
      <p className="text-sm text-muted">{common('translateHint')}</p>

      <section className={`${ui.card} space-y-4`}>
        {textField('name', t('name'))}
        {textField('description', t('description'), true)}
        {textField('pairing', t('pairing'))}
        {textField('includedEquipment', t('equipment'))}
        <div className="grid gap-4 sm:grid-cols-3">
          {(
            [
              ['durationMinutes', t('duration'), 30],
              ['minGuests', t('minGuests'), 1],
              ['maxGuests', t('maxGuests'), 1],
            ] as const
          ).map(([key, label, min]) => (
            <div key={key}>
              <label htmlFor={key} className={ui.label}>
                {label}
              </label>
              <input
                id={key}
                type="number"
                min={min}
                value={draft[key]}
                onChange={(e) => patch({ [key]: Number(e.target.value) })}
                className={ui.input}
              />
            </div>
          ))}
        </div>
      </section>

      <section className={`${ui.card} space-y-4`}>
        <div>
          <h2 className="font-display text-xl font-semibold">{t('inclusionsTitle')}</h2>
          <p className="mt-1 text-sm text-muted">{t('inclusionsHint')}</p>
        </div>
        <fieldset>
          <legend className="sr-only">{t('inclusionsTitle')}</legend>
          <div className="grid gap-x-6 gap-y-2.5 sm:grid-cols-2 lg:grid-cols-3">
            {PACKAGE_INCLUSION_ITEMS.map((item) => (
              <label
                key={item}
                className="flex min-h-11 cursor-pointer items-center gap-2.5 text-sm"
              >
                <input
                  type="checkbox"
                  checked={draft.inclusions[item]}
                  onChange={(e) =>
                    patch({ inclusions: { ...draft.inclusions, [item]: e.target.checked } })
                  }
                  className="h-4 w-4 accent-brand-700"
                />
                {included(item)}
              </label>
            ))}
          </div>
        </fieldset>
        {textField('inclusionsNote', t('inclusionsNote'), true)}
        <p className={ui.hint}>{t('inclusionsNoteHint')}</p>
      </section>

      <section className={`${ui.card} space-y-5`}>
        <h2 className="font-display text-xl font-semibold">{t('coursesTitle')}</h2>
        {dishes.length === 0 && <Alert tone="warning">{t('noDishes')}</Alert>}
        {draft.courses.map((course, index) => (
          <fieldset key={index} className="space-y-3 rounded-xl border border-line p-4">
            <div className="grid gap-3 md:grid-cols-2">
              {(['es', 'en'] as const).map((lang) => (
                <div key={lang}>
                  <label htmlFor={`course-${index}-${lang}`} className={ui.label}>
                    {t('courseName')} · {common(lang)}
                  </label>
                  <input
                    id={`course-${index}-${lang}`}
                    value={course.name[lang]}
                    onChange={(e) =>
                      updateCourse(index, { name: { ...course.name, [lang]: e.target.value } })
                    }
                    className={ui.input}
                  />
                </div>
              ))}
            </div>
            <div className="flex flex-wrap items-end gap-4">
              <div>
                <label htmlFor={`mode-${index}`} className={ui.label}>
                  {t('mode')}
                </label>
                <select
                  id={`mode-${index}`}
                  value={course.mode}
                  onChange={(e) => {
                    const mode = e.target.value as CourseDraft['mode'];
                    updateCourse(index, {
                      mode,
                      chooseCount: mode === 'choose_n' ? (course.chooseCount ?? 1) : null,
                    });
                  }}
                  className={ui.input}
                >
                  <option value="all_included">{t('allIncluded')}</option>
                  <option value="choose_n">{t('chooseN')}</option>
                </select>
              </div>
              {course.mode === 'choose_n' && (
                <div>
                  <label htmlFor={`count-${index}`} className={ui.label}>
                    {t('chooseCount')}
                  </label>
                  <input
                    id={`count-${index}`}
                    type="number"
                    min={1}
                    value={course.chooseCount ?? 1}
                    onChange={(e) => updateCourse(index, { chooseCount: Number(e.target.value) })}
                    className={`${ui.input} w-20`}
                  />
                </div>
              )}
              {draft.courses.length > 1 && (
                <button
                  type="button"
                  onClick={() => patch({ courses: draft.courses.filter((_, i) => i !== index) })}
                  className="text-sm text-red-700 hover:underline"
                >
                  {t('remove')}
                </button>
              )}
            </div>
            <div>
              <p className={ui.label}>{t('dishesOf')}</p>
              <div className="grid gap-1.5 sm:grid-cols-2">
                {dishes.map((dish) => (
                  <label key={dish.id} className="flex items-center gap-2 text-sm">
                    <input
                      type="checkbox"
                      checked={course.dishIds.includes(dish.id)}
                      onChange={(e) =>
                        updateCourse(index, {
                          dishIds: e.target.checked
                            ? [...course.dishIds, dish.id]
                            : course.dishIds.filter((id) => id !== dish.id),
                        })
                      }
                      className="h-4 w-4 accent-brand-700"
                    />
                    {dish.name}
                  </label>
                ))}
              </div>
            </div>
          </fieldset>
        ))}
        {draft.courses.length < 8 && (
          <button
            type="button"
            onClick={() =>
              patch({
                courses: [
                  ...draft.courses,
                  {
                    name: { es: '', en: '' },
                    mode: 'all_included',
                    chooseCount: null,
                    dishIds: [],
                  },
                ],
              })
            }
            className={ui.buttonSecondary}
          >
            {t('addCourse')}
          </button>
        )}
      </section>

      <section className={`${ui.card} space-y-4`}>
        <h2 className="font-display text-xl font-semibold">{t('tiersTitle')}</h2>
        <p className="text-sm text-muted">{t('tiersHint')}</p>
        {guideline && <p className="text-sm text-brand-800">{guideline}</p>}
        {draft.tiers.map((tier, index) => (
          <div key={index} className="flex flex-wrap items-end gap-3">
            {(
              [
                ['minGuests', t('from')],
                ['maxGuests', t('to')],
                ['pricePesos', t('price')],
              ] as const
            ).map(([key, label]) => (
              <div key={key}>
                <label htmlFor={`tier-${index}-${key}`} className={ui.label}>
                  {label}
                </label>
                <input
                  id={`tier-${index}-${key}`}
                  type="number"
                  min={key === 'pricePesos' ? 0 : 1}
                  step={key === 'pricePesos' ? 10 : 1}
                  value={tier[key]}
                  onChange={(e) => updateTier(index, { [key]: Number(e.target.value) })}
                  className={`${ui.input} w-36`}
                />
              </div>
            ))}
            {draft.tiers.length > 1 && (
              <button
                type="button"
                onClick={() => patch({ tiers: draft.tiers.filter((_, i) => i !== index) })}
                className="pb-2.5 text-sm text-red-700 hover:underline"
              >
                {t('remove')}
              </button>
            )}
          </div>
        ))}
        <button
          type="button"
          onClick={() => {
            const last = draft.tiers[draft.tiers.length - 1];
            patch({
              tiers: [
                ...draft.tiers,
                {
                  minGuests: (last?.maxGuests ?? 0) + 1,
                  maxGuests: (last?.maxGuests ?? 0) + 4,
                  pricePesos: last?.pricePesos ?? 0,
                },
              ],
            });
          }}
          className={ui.buttonSecondary}
        >
          {t('addTier')}
        </button>
      </section>

      <label className="flex items-center gap-2 text-sm">
        <input
          type="checkbox"
          checked={retranslate}
          onChange={(e) => setRetranslate(e.target.checked)}
          className="h-4 w-4 accent-brand-700"
        />
        {common('retranslate')}
      </label>
      <div className="flex gap-3">
        <button type="submit" disabled={pending} className={ui.buttonPrimary}>
          {t('save')}
        </button>
        <Link href="/ally/packages" className={ui.buttonSecondary}>
          {common('back')}
        </Link>
      </div>
    </form>
  );
}
