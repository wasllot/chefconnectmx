'use client';

import { Loader2, Save } from 'lucide-react';
import { useTranslations } from 'next-intl';
import { useState, useTransition } from 'react';
import { toast } from 'sonner';
import {
  SCHEMA_TYPES,
  type SeoEntityType,
  type SeoTemplateInput,
} from '@/application/read-models/seo-admin';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { cn } from '@/components/ui/cn';
import { Label, NativeSelect } from '@/components/ui/field';
import { textWidth, TITLE_MAX_WIDTH_PX } from '@/domain/seo/pixel-width';
import { VARIABLES_BY_ENTITY, renderTemplate, type TemplateVars } from '@/domain/seo/templates';
import { LOCALES, type Locale } from '@/domain/shared/types';
import { saveTemplatesAction } from '@/web/seo/actions';
import { CheckboxField, useErrorMessage } from '../editor/parts';
import { VariableField } from '../editor/variable-field';

export interface TemplateRow {
  readonly entityType: SeoEntityType;
  readonly locale: Locale;
  readonly titleTpl: string;
  readonly descriptionTpl: string;
  readonly ogTitleTpl: string;
  readonly ogDescriptionTpl: string;
  readonly robotsIndex: boolean;
  readonly robotsFollow: boolean;
  readonly schemaType: string;
  readonly isDefault: boolean;
}

const TYPES: readonly SeoEntityType[] = ['page', 'ally', 'zone', 'occasion', 'listing'];

/**
 * Plantillas SEO por tipo de entidad e idioma (solo `admin`): título, descripción, textos para compartir, robots y
 * schema por omisión, con fichas de variables y vista previa en vivo con datos reales del catálogo.
 */
export function TemplatesEditor({
  templates,
  samples,
  siteName,
  separator,
}: {
  templates: readonly TemplateRow[];
  /** Variables de ejemplo por tipo e idioma (`zone:es` → { zone: 'Sayulita', … }). */
  samples: Readonly<Record<string, TemplateVars>>;
  siteName: string;
  separator: string;
}) {
  const t = useTranslations('seo.admin.templates');
  const types = useTranslations('seo.entityTypes');
  const [active, setActive] = useState<SeoEntityType>('page');
  const [rows, setRows] = useState(templates);
  const [saving, startSaving] = useTransition();
  const errorMessage = useErrorMessage();

  const update = (locale: Locale, changes: Partial<TemplateRow>) =>
    setRows((current) =>
      current.map((row) =>
        row.entityType === active && row.locale === locale ? { ...row, ...changes } : row,
      ),
    );

  const save = () =>
    startSaving(async () => {
      const payload: SeoTemplateInput[] = rows
        .filter((row) => row.entityType === active)
        .map((row) => ({
          entityType: row.entityType,
          locale: row.locale,
          titleTpl: row.titleTpl,
          descriptionTpl: row.descriptionTpl || null,
          ogTitleTpl: row.ogTitleTpl || null,
          ogDescriptionTpl: row.ogDescriptionTpl || null,
          robotsDefault: { index: row.robotsIndex, follow: row.robotsFollow },
          schemaType: row.schemaType,
        }));
      const result = await saveTemplatesAction(payload);
      if (result.ok) {
        setRows((current) =>
          current.map((row) => (row.entityType === active ? { ...row, isDefault: false } : row)),
        );
        toast.success(t('saved'));
      } else toast.error(errorMessage(result.code, result.reason));
    });

  return (
    <div className="space-y-5">
      <div role="tablist" aria-label={t('typesLabel')} className="flex flex-wrap gap-2">
        {TYPES.map((type) => (
          <button
            key={type}
            type="button"
            role="tab"
            aria-selected={type === active}
            onClick={() => setActive(type)}
            className={cn(
              'inline-flex min-h-10 items-center rounded-full border px-4 text-sm font-medium transition-colors',
              type === active
                ? 'border-night bg-night text-cream'
                : 'border-line bg-white text-stone hover:border-brand-300 hover:text-ink',
            )}
          >
            {types(`${type}Plural`)}
          </button>
        ))}
      </div>

      <div role="tabpanel" className="grid gap-5 xl:grid-cols-2">
        {LOCALES.map((locale) => {
          const row = rows.find((r) => r.entityType === active && r.locale === locale);
          if (!row) return null;
          const vars: TemplateVars = { ...samples[`${active}:${locale}`], sitename: siteName };
          const title = renderTemplate(row.titleTpl, vars, separator);
          const description = renderTemplate(row.descriptionTpl, vars, separator);
          const width = Math.round(textWidth(title));
          return (
            <TemplateCard
              key={`${active}:${locale}`}
              row={row}
              title={title}
              description={description}
              width={width}
              onChange={(changes) => update(locale, changes)}
            />
          );
        })}
      </div>

      <div className="sticky bottom-4 z-10 flex items-center justify-between gap-3 rounded-2xl border border-line bg-white/95 px-4 py-3 shadow-sm backdrop-blur">
        <p className="text-xs text-stone">{t('saveHint', { type: types(`${active}Plural`) })}</p>
        <Button type="button" variant="primary" size="sm" onClick={save} disabled={saving}>
          {saving ? (
            <Loader2 className="animate-spin" aria-hidden="true" />
          ) : (
            <Save aria-hidden="true" />
          )}
          {t('save')}
        </Button>
      </div>
    </div>
  );
}

function TemplateCard({
  row,
  title,
  description,
  width,
  onChange,
}: {
  row: TemplateRow;
  title: string;
  description: string;
  width: number;
  onChange: (changes: Partial<TemplateRow>) => void;
}) {
  const t = useTranslations('seo.admin.templates');
  const schema = useTranslations('seo.schemaTypes');
  const variables = VARIABLES_BY_ENTITY[row.entityType];
  return (
    <Card>
      <CardHeader>
        <CardTitle>{t(`locales.${row.locale}`)}</CardTitle>
        {row.isDefault && <Badge tone="neutral">{t('factory')}</Badge>}
      </CardHeader>
      <CardContent className="space-y-5">
        <VariableField
          label={t('titleTpl')}
          value={row.titleTpl}
          onChange={(value) => onChange({ titleTpl: value })}
          variables={variables}
          maxLength={300}
        />
        <VariableField
          label={t('descriptionTpl')}
          value={row.descriptionTpl}
          onChange={(value) => onChange({ descriptionTpl: value })}
          variables={variables}
          multiline
          maxLength={500}
        />
        <div
          className="rounded-xl border border-line bg-cream/60 p-3.5"
          style={{ fontFamily: 'Arial, Helvetica, sans-serif' }}
        >
          <p
            className="text-[0.6875rem] font-semibold tracking-[0.12em] text-stone uppercase"
            style={{ fontFamily: 'inherit' }}
          >
            {t('preview')}
          </p>
          <p
            className={cn(
              'mt-1.5 text-[18px] leading-snug text-[#1a0dab]',
              width > TITLE_MAX_WIDTH_PX && 'text-danger',
            )}
          >
            {title || '—'}
          </p>
          <p className="mt-1 text-[13px] leading-relaxed text-[#4d5156]">{description || '—'}</p>
          <p
            className={cn(
              'mt-2 text-[0.6875rem]',
              width > TITLE_MAX_WIDTH_PX ? 'text-danger' : 'text-stone',
            )}
          >
            {t('width', { width, max: TITLE_MAX_WIDTH_PX })}
          </p>
        </div>
        <VariableField
          label={t('ogTitleTpl')}
          value={row.ogTitleTpl}
          onChange={(value) => onChange({ ogTitleTpl: value })}
          variables={variables}
          maxLength={300}
          hint={t('ogHint')}
        />
        <VariableField
          label={t('ogDescriptionTpl')}
          value={row.ogDescriptionTpl}
          onChange={(value) => onChange({ ogDescriptionTpl: value })}
          variables={variables}
          multiline
          maxLength={500}
        />
        <div className="grid gap-4 sm:grid-cols-2">
          <div className="space-y-3">
            <CheckboxField
              label={t('robotsIndex')}
              checked={row.robotsIndex}
              onChange={(checked) => onChange({ robotsIndex: checked })}
            />
            <CheckboxField
              label={t('robotsFollow')}
              checked={row.robotsFollow}
              onChange={(checked) => onChange({ robotsFollow: checked })}
            />
          </div>
          <div>
            <Label htmlFor={`schema-${row.entityType}-${row.locale}`}>{t('schemaType')}</Label>
            <NativeSelect
              id={`schema-${row.entityType}-${row.locale}`}
              value={row.schemaType}
              onChange={(event) => onChange({ schemaType: event.target.value })}
            >
              {SCHEMA_TYPES.map((type) => (
                <option key={type} value={type}>
                  {schema(type)}
                </option>
              ))}
            </NativeSelect>
          </div>
        </div>
      </CardContent>
    </Card>
  );
}
