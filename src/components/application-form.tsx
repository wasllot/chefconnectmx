'use client';

import { useLocale, useTranslations } from 'next-intl';
import { useActionState } from 'react';
import { keepFieldsOnSubmit } from '@/components/keep-fields-on-submit';
import { ALLY_DOCUMENT_TYPES } from '@/domain/ally/ally-profile';
import { ALLY_TYPES } from '@/domain/ally/ally-type';
import type { Locale } from '@/domain/shared/types';
import { submitApplicationAction } from '@/web/actions/apply';
import { Alert } from './alert';
import { ui } from './ui';

/** Formulario de solicitud de alta. Conserva lo escrito si hay un error (los archivos hay que volver a elegirlos). */
export function ApplicationForm({
  defaults,
  resubmit,
}: {
  defaults: {
    type: string;
    displayName: string;
    years: string;
    languages: string;
    transport: string;
    certifications: string;
  };
  resubmit: boolean;
}) {
  const t = useTranslations('apply');
  const types = useTranslations('allyTypes');
  const errors = useTranslations('errors');
  const locale = useLocale() as Locale;
  const [state, action, pending] = useActionState(
    submitApplicationAction.bind(null, locale),
    undefined,
  );
  const value = (name: string, fallback: string) => state?.values[name] ?? fallback;

  return (
    <form action={action} onSubmit={keepFieldsOnSubmit(action)} className={`${ui.card} space-y-6`}>
      {state?.errorCode && <Alert tone="error">{errors(state.errorCode)}</Alert>}

      <div className="grid gap-4 md:grid-cols-2">
        <div>
          <label htmlFor="type" className={ui.label}>
            {t('type')}
          </label>
          <select
            id="type"
            name="type"
            defaultValue={value('type', defaults.type)}
            className={ui.input}
          >
            {ALLY_TYPES.map((type) => (
              <option key={type} value={type}>
                {types(type)}
              </option>
            ))}
          </select>
        </div>
        <div>
          <label htmlFor="displayName" className={ui.label}>
            {t('name')}
          </label>
          <input
            id="displayName"
            name="displayName"
            required
            minLength={2}
            maxLength={80}
            defaultValue={value('displayName', defaults.displayName)}
            className={ui.input}
          />
          <p className={ui.hint}>{t('nameHint')}</p>
        </div>
        <div>
          <label htmlFor="yearsOfExperience" className={ui.label}>
            {t('experience')}
          </label>
          <input
            id="yearsOfExperience"
            name="yearsOfExperience"
            type="number"
            min={0}
            max={80}
            required
            defaultValue={value('yearsOfExperience', defaults.years)}
            className={ui.input}
          />
        </div>
        <div>
          <label htmlFor="languages" className={ui.label}>
            {t('languages')}
          </label>
          <input
            id="languages"
            name="languages"
            defaultValue={value('languages', defaults.languages)}
            className={ui.input}
          />
        </div>
        <div>
          <label htmlFor="transport" className={ui.label}>
            {t('transport')}
          </label>
          <input
            id="transport"
            name="transport"
            defaultValue={value('transport', defaults.transport)}
            className={ui.input}
          />
        </div>
        <div>
          <label htmlFor="certifications" className={ui.label}>
            {t('certifications')}
          </label>
          <input
            id="certifications"
            name="certifications"
            defaultValue={value('certifications', defaults.certifications)}
            className={ui.input}
          />
        </div>
        <div>
          <label htmlFor="curp" className={ui.label}>
            {t('curp')}
          </label>
          <input
            id="curp"
            name="curp"
            required
            maxLength={18}
            autoCapitalize="characters"
            defaultValue={value('curp', '')}
            className={`${ui.input} uppercase`}
          />
        </div>
        <div>
          <label htmlFor="rfc" className={ui.label}>
            {t('rfc')}
          </label>
          <input
            id="rfc"
            name="rfc"
            required
            maxLength={13}
            autoCapitalize="characters"
            defaultValue={value('rfc', '')}
            className={`${ui.input} uppercase`}
          />
        </div>
      </div>

      <fieldset className="space-y-3">
        <legend className="text-title">{t('documentsTitle')}</legend>
        <p className="text-sm text-muted">{t('documentsHint')}</p>
        {ALLY_DOCUMENT_TYPES.map((type) => (
          <div key={type}>
            <label htmlFor={`file_${type}`} className={ui.label}>
              {t(`documents.${type}`)}
            </label>
            <input
              id={`file_${type}`}
              name={`file_${type}`}
              type="file"
              required
              accept={
                type === 'professional_photo'
                  ? 'image/jpeg,image/png,image/webp'
                  : 'application/pdf,image/jpeg,image/png,image/webp'
              }
              className="block w-full text-sm text-stone file:mr-4 file:min-h-11 file:cursor-pointer file:rounded-full file:border file:border-ink/25 file:bg-white file:px-5 file:text-sm file:font-semibold file:text-ink hover:file:border-ink/60"
            />
          </div>
        ))}
      </fieldset>

      <button type="submit" disabled={pending} className={ui.buttonPrimary}>
        {resubmit ? t('resubmit') : t('submit')}
      </button>
    </form>
  );
}
