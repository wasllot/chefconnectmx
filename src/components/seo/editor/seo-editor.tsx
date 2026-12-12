'use client';

import { Copy, Loader2, Plus, Save, Search, X } from 'lucide-react';
import { useLocale, useTranslations } from 'next-intl';
import { useEffect, useEffectEvent, useMemo, useState, useTransition, type ReactNode } from 'react';
import { toast } from 'sonner';
import { MediaPicker } from '@/components/cms/media/media-picker';
import { Button } from '@/components/ui/button';
import { cn } from '@/components/ui/cn';
import { FieldHint, Input, Label, NativeSelect, Textarea } from '@/components/ui/field';
import { SCHEMA_TYPES, type LinkSuggestion } from '@/application/read-models/seo-admin';
import { analyzeDocument, analyzeMetadata, toSnapshot } from '@/domain/seo/analysis/analyze';
import { fold } from '@/domain/seo/analysis/normalize';
import type { AnalysisGroup, AnalysisReport } from '@/domain/seo/analysis/types';
import {
  META_DESCRIPTION_MAX,
  META_DESCRIPTION_MIN,
  TITLE_MIN_WIDTH_PX,
} from '@/domain/seo/analysis/seo-checks';
import type { SeoDocument } from '@/domain/seo/document';
import { excerptOf } from '@/domain/seo/excerpt';
import { TITLE_MAX_WIDTH_PX, textWidth } from '@/domain/seo/pixel-width';
import { renderTemplate } from '@/domain/seo/templates';
import {
  duplicateTitlesAction,
  keyphraseUsageAction,
  mediaPreviewAction,
  saveSeoMetaAction,
  suggestLinksAction,
} from '@/web/seo/actions';
import {
  parseOverrides,
  type SeoEditorContext,
  type SeoFormValues,
  type SharePreviewImage,
} from '@/web/seo/form';
import { AnalysisResults, ScoreBadge } from './analysis-results';
import { LengthMeter } from './length-meter';
import { CheckboxField, EditorSection, useErrorMessage } from './parts';
import { SerpPreview } from './serp-preview';
import { SocialPreview, imageWarnings } from './social-preview';
import { VariableField } from './variable-field';

const ANALYSIS_DELAY_MS = 500;
const KEYPHRASE_DELAY_MS = 800;

export interface SeoEditorProps {
  readonly context: SeoEditorContext;
  readonly initialValues: SeoFormValues;
  /** `page`: análisis completo del contenido del builder. `entity`: solo metadatos. */
  readonly mode: 'page' | 'entity';
  /** `narrow`: columna lateral del builder. `wide`: pantalla del panel SEO (análisis a la derecha). */
  readonly layout: 'narrow' | 'wide';
  /** Solo páginas: el contenido actual del editor. */
  readonly getDocument?: () => SeoDocument;
  /** Solo páginas: cambia cada vez que cambia el contenido. */
  readonly revision?: number;
  /** Contenido extra arriba (p. ej. estado de la página). */
  readonly header?: ReactNode;
}

const EMPTY_DOCUMENT_BLOCKS: SeoDocument['blocks'] = [];

/**
 * Editor SEO al estilo de los plugins de WordPress, con nuestra marca: frase clave, apariencia en buscadores (con
 * variables, medidores y vista previa de Google), redes sociales, opciones avanzadas y el análisis con semáforo, que se
 * recalcula con un retardo al cambiar el contenido o los campos. Guarda vía API junto con los puntajes y la instantánea.
 */
export function SeoEditor({
  context,
  initialValues,
  mode,
  layout,
  getDocument,
  revision = 0,
  header,
}: SeoEditorProps) {
  const t = useTranslations('seo.editor');
  const ta = useTranslations('seo.analysis');
  const locale = useLocale();
  const errorMessage = useErrorMessage();
  const [values, setValues] = useState<SeoFormValues>(initialValues);
  const [saved, setSaved] = useState<SeoFormValues>(initialValues);
  const [report, setReport] = useState<AnalysisReport | null>(null);
  const [metadataReport, setMetadataReport] = useState<AnalysisGroup | null>(null);
  const [excerpt, setExcerpt] = useState('');
  const [contentImage, setContentImage] = useState<string | null>(null);
  const [usage, setUsage] = useState<{ count: number; labels: readonly string[] } | null>(null);
  const [duplicates, setDuplicates] = useState(context.duplicateTitles);
  const [ogImage, setOgImage] = useState<SharePreviewImage | null>(context.ogImage);
  const [saving, startSaving] = useTransition();
  const dirty = useMemo(() => JSON.stringify(values) !== JSON.stringify(saved), [values, saved]);

  const set = <K extends keyof SeoFormValues>(key: K, value: SeoFormValues[K]) =>
    setValues((current) => ({ ...current, [key]: value }));

  // ---- Textos efectivos (lo que saldrá) -------------------------------------------------------------------------
  const vars = useMemo(
    () => ({ ...context.vars, ...(mode === 'page' ? { excerpt } : {}) }),
    [context.vars, mode, excerpt],
  );
  const render = (template: string) => renderTemplate(template, vars, context.separator);
  const templateTitle = context.titleTemplate
    ? render(context.titleTemplate)
    : context.fallbackTitle;
  const templateDescription = context.descriptionTemplate
    ? render(context.descriptionTemplate)
    : context.fallbackDescription;
  const effectiveTitle = values.seoTitle.trim() ? render(values.seoTitle) : templateTitle;
  const effectiveDescription = values.metaDescription.trim()
    ? render(values.metaDescription)
    : templateDescription;
  const shareTitle = values.ogTitle.trim() ? render(values.ogTitle) : effectiveTitle;
  const shareDescription = values.ogDescription.trim()
    ? render(values.ogDescription)
    : effectiveDescription;
  const shareImage: SharePreviewImage | null =
    ogImage ??
    (contentImage
      ? { mediaId: null, url: contentImage, width: null, height: null, sizeBytes: null }
      : context.defaultImage);
  const previewUrl = values.canonicalUrl.trim() || context.publicUrl;

  const duplicateTitleCount = useMemo(() => {
    if (!duplicates) return null;
    const key = fold(effectiveTitle).trim();
    const group = duplicates.find((candidate) => fold(candidate.value).trim() === key);
    if (!group) return 0;
    return group.items.filter(
      (item) =>
        !(
          item.entityType === context.entityType &&
          item.entityId === context.entityId &&
          item.locale === context.locale
        ),
    ).length;
  }, [duplicates, effectiveTitle, context.entityType, context.entityId, context.locale]);

  // ---- Análisis con retardo -------------------------------------------------------------------------------------
  const analyze = useEffectEvent(() => {
    const analysisContext = {
      keyphraseUsedBy: usage?.count ?? null,
      duplicateTitleCount,
      robotsIndex: values.robotsIndex,
      canonicalUrl: values.canonicalUrl.trim() || null,
      selfUrl: context.publicUrl,
    };
    const base = {
      seoTitle: effectiveTitle,
      metaDescription: effectiveDescription,
      focusKeyphrase: values.focusKeyphrase.trim() || null,
      relatedKeyphrases: values.relatedKeyphrases.filter((k) => k.trim()),
      cornerstone: values.cornerstone,
    };
    if (mode === 'page' && getDocument) {
      const doc = getDocument();
      const nextExcerpt = excerptOf(doc);
      setExcerpt(nextExcerpt);
      setContentImage(doc.images.find((image) => image.src)?.src ?? null);
      const title = values.seoTitle.trim()
        ? renderTemplate(
            values.seoTitle,
            { ...context.vars, excerpt: nextExcerpt },
            context.separator,
          )
        : context.titleTemplate
          ? renderTemplate(
              context.titleTemplate,
              { ...context.vars, excerpt: nextExcerpt },
              context.separator,
            )
          : context.fallbackTitle;
      const description = values.metaDescription.trim()
        ? renderTemplate(
            values.metaDescription,
            { ...context.vars, excerpt: nextExcerpt },
            context.separator,
          )
        : context.descriptionTemplate
          ? renderTemplate(
              context.descriptionTemplate,
              { ...context.vars, excerpt: nextExcerpt },
              context.separator,
            )
          : context.fallbackDescription;
      setReport(
        analyzeDocument(
          {
            ...doc,
            ...base,
            seoTitle: title,
            metaDescription: description,
            path: doc.path || new URL(context.publicUrl).pathname,
          },
          analysisContext,
        ),
      );
    } else {
      setMetadataReport(
        analyzeMetadata(
          {
            locale: context.locale,
            path: new URL(context.publicUrl).pathname,
            ...base,
            blocks: EMPTY_DOCUMENT_BLOCKS,
            images: [],
            links: [],
          },
          analysisContext,
        ),
      );
    }
  });

  useEffect(() => {
    const timer = setTimeout(analyze, ANALYSIS_DELAY_MS);
    return () => clearTimeout(timer);
  }, [revision, values, usage, duplicateTitleCount]);

  // ---- «Frase clave ya usada» (API), con retardo ----------------------------------------------------------------
  const keyphrase = values.focusKeyphrase.trim();
  useEffect(() => {
    let cancelled = false;
    const timer = setTimeout(async () => {
      if (!keyphrase) {
        if (!cancelled) setUsage(null);
        return;
      }
      const result = await keyphraseUsageAction(
        context.entityType,
        context.entityId,
        context.locale,
        keyphrase,
      );
      if (!cancelled)
        setUsage(result.ok ? { count: result.value.count, labels: result.value.labels } : null);
    }, KEYPHRASE_DELAY_MS);
    return () => {
      cancelled = true;
      clearTimeout(timer);
    };
  }, [keyphrase, context.entityType, context.entityId, context.locale]);

  // ---- Títulos repetidos (auditoría), una vez -------------------------------------------------------------------
  useEffect(() => {
    if (duplicates !== null) return;
    let cancelled = false;
    void duplicateTitlesAction().then((result) => {
      if (!cancelled && result.ok) setDuplicates(result.value);
    });
    return () => {
      cancelled = true;
    };
  }, [duplicates]);

  // ---- Guardar ---------------------------------------------------------------------------------------------------
  const seoGroup = mode === 'page' ? (report?.seo ?? null) : metadataReport;
  const readabilityGroup = mode === 'page' ? (report?.readability ?? null) : null;
  const overridesValid = parseOverrides(values.schemaOverrides) !== null;

  const save = () =>
    startSaving(async () => {
      const result = await saveSeoMetaAction(
        context.entityType,
        context.entityId,
        context.locale,
        values,
        {
          scoreSeo: seoGroup?.score ?? null,
          scoreReadability: readabilityGroup?.score ?? null,
          snapshot: seoGroup
            ? (toSnapshot(seoGroup, readabilityGroup, new Date()) as unknown as Record<
                string,
                unknown
              >)
            : null,
        },
      );
      if (result.ok) {
        setValues(result.value.values);
        setSaved(result.value.values);
        toast.success(t('saved'));
      } else {
        toast.error(errorMessage(result.code, result.reason), { duration: 10_000 });
      }
    });

  // ---- Medidores -------------------------------------------------------------------------------------------------
  const titleWidth = Math.round(textWidth(effectiveTitle));
  const titleRating =
    titleWidth === 0 || titleWidth > TITLE_MAX_WIDTH_PX
      ? 'problem'
      : titleWidth < TITLE_MIN_WIDTH_PX
        ? 'improvable'
        : 'good';
  const descriptionLength = [...effectiveDescription].length;
  const descriptionRating =
    descriptionLength === 0
      ? 'problem'
      : descriptionLength < META_DESCRIPTION_MIN || descriptionLength > META_DESCRIPTION_MAX
        ? 'improvable'
        : 'good';

  const scores = (
    <div className={cn('grid gap-2', mode === 'page' ? 'grid-cols-2' : 'grid-cols-1')}>
      <ScoreBadge label={ta('seo')} group={seoGroup} />
      {mode === 'page' && <ScoreBadge label={ta('readability')} group={readabilityGroup} />}
    </div>
  );

  const analysisPanel = (
    <div className="space-y-5">
      {seoGroup && (
        <section aria-labelledby="seo-analysis-seo" className="space-y-3">
          <h3 id="seo-analysis-seo" className="text-sm font-semibold text-ink">
            {ta('seoResults')}
          </h3>
          <AnalysisResults group={seoGroup} />
        </section>
      )}
      {readabilityGroup && (
        <section aria-labelledby="seo-analysis-readability" className="space-y-3">
          <h3 id="seo-analysis-readability" className="text-sm font-semibold text-ink">
            {ta('readabilityResults')}
          </h3>
          <AnalysisResults group={readabilityGroup} />
        </section>
      )}
      {!seoGroup && (
        <p className="flex items-center gap-2 text-sm text-stone">
          <Loader2 className="size-4 animate-spin" aria-hidden="true" />
          {ta('analyzing')}
        </p>
      )}
      <p className="text-[0.6875rem] leading-relaxed text-stone">{ta('disclaimer')}</p>
    </div>
  );

  const sections = (
    <>
      <EditorSection
        title={t('sections.keyphrase')}
        description={t('sections.keyphraseHint')}
        status={seoGroup?.results.find((r) => r.id === 'keyphraseLength')?.rating ?? null}
        defaultOpen
      >
        <div>
          <Label htmlFor="seo-focus">{t('focusKeyphrase')}</Label>
          <Input
            id="seo-focus"
            value={values.focusKeyphrase}
            maxLength={100}
            placeholder={t('focusKeyphrasePlaceholder')}
            onChange={(event) => set('focusKeyphrase', event.target.value)}
          />
          <FieldHint>{t('focusKeyphraseHint')}</FieldHint>
          {usage && usage.count > 0 && (
            <p className="mt-1.5 text-xs text-warning">
              {t('usedBy', { count: usage.count, labels: usage.labels.join(', ') })}
            </p>
          )}
        </div>
        <RelatedKeyphrases
          value={values.relatedKeyphrases}
          onChange={(related) => set('relatedKeyphrases', related)}
        />
      </EditorSection>

      <EditorSection
        title={t('sections.search')}
        description={t('sections.searchHint')}
        status={
          titleRating === 'good' && descriptionRating === 'good'
            ? 'good'
            : titleRating === 'problem' || descriptionRating === 'problem'
              ? 'problem'
              : 'improvable'
        }
        defaultOpen={layout === 'wide'}
      >
        <VariableField
          label={t('seoTitle')}
          value={values.seoTitle}
          onChange={(value) => set('seoTitle', value)}
          variables={context.variables}
          placeholder={templateTitle}
          maxLength={160}
          meter={
            <LengthMeter
              value={titleWidth}
              max={TITLE_MAX_WIDTH_PX}
              rating={titleRating}
              label={t('pixels', { width: titleWidth, max: TITLE_MAX_WIDTH_PX })}
            />
          }
          hint={values.seoTitle.trim() ? t('result', { text: effectiveTitle }) : t('usingTemplate')}
        />
        <VariableField
          label={t('metaDescription')}
          value={values.metaDescription}
          onChange={(value) => set('metaDescription', value)}
          variables={context.variables}
          placeholder={templateDescription || t('metaDescriptionPlaceholder')}
          multiline
          maxLength={320}
          meter={
            <LengthMeter
              value={descriptionLength}
              max={META_DESCRIPTION_MAX + 20}
              rating={descriptionRating}
              label={t('characters', {
                length: descriptionLength,
                min: META_DESCRIPTION_MIN,
                max: META_DESCRIPTION_MAX,
              })}
            />
          }
          hint={
            values.metaDescription.trim()
              ? t('result', { text: effectiveDescription })
              : t('usingTemplate')
          }
        />
        <SerpPreview
          title={effectiveTitle}
          description={effectiveDescription}
          url={previewUrl}
          siteName={context.siteName}
        />
      </EditorSection>

      <EditorSection title={t('sections.social')} description={t('sections.socialHint')}>
        <VariableField
          label={t('ogTitle')}
          value={values.ogTitle}
          onChange={(value) => set('ogTitle', value)}
          variables={context.variables}
          placeholder={effectiveTitle}
          maxLength={160}
          hint={t('ogTitleHint')}
        />
        <VariableField
          label={t('ogDescription')}
          value={values.ogDescription}
          onChange={(value) => set('ogDescription', value)}
          variables={context.variables}
          placeholder={effectiveDescription}
          multiline
          maxLength={320}
        />
        <ShareImageField
          image={ogImage}
          fallback={shareImage}
          onChange={async (mediaId) => {
            set('ogImageMediaId', mediaId);
            if (!mediaId) return setOgImage(null);
            const result = await mediaPreviewAction(mediaId);
            setOgImage(result.ok ? result.value : null);
          }}
          mediaId={values.ogImageMediaId}
        />
        <div>
          <Label htmlFor="seo-twitter-card">{t('twitterCard')}</Label>
          <NativeSelect
            id="seo-twitter-card"
            value={values.twitterCard}
            onChange={(event) =>
              set(
                'twitterCard',
                event.target.value === 'summary' ? 'summary' : 'summary_large_image',
              )
            }
          >
            <option value="summary_large_image">{t('twitterLarge')}</option>
            <option value="summary">{t('twitterSummary')}</option>
          </NativeSelect>
        </div>
        <SocialPreview
          title={shareTitle}
          description={shareDescription}
          url={previewUrl}
          image={shareImage}
          twitterCard={values.twitterCard}
        />
      </EditorSection>

      <EditorSection
        title={t('sections.advanced')}
        description={t('sections.advancedHint')}
        status={
          values.robotsIndex ? (values.canonicalUrl.trim() ? 'improvable' : 'good') : 'problem'
        }
      >
        <AdvancedFields
          values={values}
          set={set}
          context={context}
          overridesValid={overridesValid}
        />
      </EditorSection>

      {mode === 'page' && (
        <EditorSection title={t('sections.links')} description={t('sections.linksHint')}>
          <LinkSuggestions initialQuery={values.focusKeyphrase} locale={context.locale} />
        </EditorSection>
      )}
    </>
  );

  const saveBar = (
    <div
      className={cn(
        'flex items-center justify-between gap-3 rounded-2xl border border-line bg-white/95 px-4 py-3 shadow-sm backdrop-blur',
        layout === 'narrow' ? 'sticky bottom-0 z-10' : 'sticky bottom-4 z-10',
      )}
    >
      <p className={cn('text-xs', dirty ? 'text-warning' : 'text-stone')} aria-live="polite">
        {saving ? t('saving') : dirty ? t('unsaved') : t('upToDate')}
      </p>
      <Button
        type="button"
        variant="primary"
        size="sm"
        onClick={save}
        disabled={saving || !overridesValid}
      >
        {saving ? (
          <Loader2 className="animate-spin" aria-hidden="true" />
        ) : (
          <Save aria-hidden="true" />
        )}
        {t('save')}
      </Button>
    </div>
  );

  if (layout === 'narrow') {
    return (
      <div className="space-y-3" lang={locale === context.locale ? undefined : context.locale}>
        {header}
        {scores}
        <EditorSection title={t('sections.analysis')} status={seoGroup?.rating ?? null} defaultOpen>
          {analysisPanel}
        </EditorSection>
        {sections}
        {saveBar}
      </div>
    );
  }

  return (
    <div className="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(300px,380px)]">
      <div className="space-y-3">
        {header}
        {sections}
        {saveBar}
      </div>
      <aside className="space-y-4 lg:sticky lg:top-6" aria-label={t('sections.analysis')}>
        {scores}
        <div className="rounded-2xl border border-line bg-white p-4 shadow-xs">{analysisPanel}</div>
      </aside>
    </div>
  );
}

// ---- Frases clave relacionadas ------------------------------------------------------------------------------------

function RelatedKeyphrases({
  value,
  onChange,
}: {
  value: readonly string[];
  onChange: (value: string[]) => void;
}) {
  const t = useTranslations('seo.editor');
  return (
    <fieldset>
      <legend className="mb-1.5 text-sm font-medium text-ink">{t('relatedKeyphrases')}</legend>
      <div className="space-y-2">
        {value.map((phrase, index) => (
          <div key={index} className="flex gap-2">
            <Input
              value={phrase}
              maxLength={100}
              aria-label={t('relatedKeyphrase', { number: index + 1 })}
              onChange={(event) =>
                onChange(value.map((item, i) => (i === index ? event.target.value : item)))
              }
            />
            <Button
              type="button"
              variant="ghost"
              size="icon"
              aria-label={t('removeRelated', { number: index + 1 })}
              onClick={() => onChange(value.filter((_, i) => i !== index))}
            >
              <X aria-hidden="true" />
            </Button>
          </div>
        ))}
      </div>
      {value.length < 4 && (
        <Button
          type="button"
          variant="link"
          size="sm"
          className="mt-2"
          onClick={() => onChange([...value, ''])}
        >
          <Plus aria-hidden="true" />
          {t('addRelated')}
        </Button>
      )}
      <FieldHint>{t('relatedHint')}</FieldHint>
    </fieldset>
  );
}

// ---- Imagen para compartir ----------------------------------------------------------------------------------------

function ShareImageField({
  image,
  fallback,
  mediaId,
  onChange,
}: {
  image: SharePreviewImage | null;
  fallback: SharePreviewImage | null;
  mediaId: string | null;
  onChange: (mediaId: string | null) => void | Promise<void>;
}) {
  const t = useTranslations('seo.editor');
  const warnings = imageWarnings(image);
  return (
    <div>
      <p className="mb-1.5 text-sm font-medium text-ink">{t('ogImage')}</p>
      <div className="flex flex-wrap items-start gap-3">
        {image ? (
          // eslint-disable-next-line @next/next/no-img-element
          <img
            src={image.url}
            alt=""
            className="h-16 w-[122px] rounded-lg border border-line object-cover"
          />
        ) : (
          <div className="flex h-16 w-[122px] items-center justify-center rounded-lg border border-dashed border-line bg-cream px-2 text-center text-[0.6875rem] text-stone">
            {t('ogImageNone')}
          </div>
        )}
        <div className="flex min-w-0 flex-1 flex-col gap-2">
          <MediaPicker
            value={mediaId}
            onChange={(id) => void onChange(id)}
            accept="image"
            label={t('chooseImage')}
          />
          {mediaId && (
            <Button
              type="button"
              variant="ghost"
              size="sm"
              className="self-start"
              onClick={() => void onChange(null)}
            >
              <X aria-hidden="true" />
              {t('removeImage')}
            </Button>
          )}
        </div>
      </div>
      {image?.width && image.height ? (
        <FieldHint>{t('imageSize', { width: image.width, height: image.height })}</FieldHint>
      ) : null}
      {warnings.map((warning) => (
        <p key={warning} className="mt-1 text-xs text-warning">
          {t(`imageWarnings.${warning}`)}
        </p>
      ))}
      {!image && fallback && <FieldHint>{t('ogImageFallback')}</FieldHint>}
    </div>
  );
}

// ---- Avanzado -----------------------------------------------------------------------------------------------------

function AdvancedFields({
  values,
  set,
  context,
  overridesValid,
}: {
  values: SeoFormValues;
  set: <K extends keyof SeoFormValues>(key: K, value: SeoFormValues[K]) => void;
  context: SeoEditorContext;
  overridesValid: boolean;
}) {
  const t = useTranslations('seo.editor');
  const ts = useTranslations('seo.schemaTypes');
  const advanced = values.robotsAdvanced;
  const setAdvanced = (changes: Partial<SeoFormValues['robotsAdvanced']>) =>
    set('robotsAdvanced', { ...advanced, ...changes });
  const numberOrNull = (raw: string): number | null => {
    if (raw.trim() === '') return null;
    const value = Number(raw);
    return Number.isInteger(value) ? value : null;
  };

  return (
    <>
      <div className="grid gap-4 sm:grid-cols-2">
        <div>
          <Label htmlFor="seo-index">{t('robotsIndex')}</Label>
          <NativeSelect
            id="seo-index"
            value={values.robotsIndex ? 'index' : 'noindex'}
            onChange={(event) => set('robotsIndex', event.target.value === 'index')}
          >
            <option value="index">{t('indexYes')}</option>
            <option value="noindex">{t('indexNo')}</option>
          </NativeSelect>
        </div>
        <div>
          <Label htmlFor="seo-follow">{t('robotsFollow')}</Label>
          <NativeSelect
            id="seo-follow"
            value={values.robotsFollow ? 'follow' : 'nofollow'}
            onChange={(event) => set('robotsFollow', event.target.value === 'follow')}
          >
            <option value="follow">{t('followYes')}</option>
            <option value="nofollow">{t('followNo')}</option>
          </NativeSelect>
        </div>
      </div>
      {!values.robotsIndex && <p className="text-xs text-danger">{t('noindexWarning')}</p>}

      <CheckboxField
        label={t('sitemapInclude')}
        hint={t('sitemapIncludeHint')}
        checked={values.robotsIndex && values.sitemapInclude}
        disabled={!values.robotsIndex}
        onChange={(checked) => set('sitemapInclude', checked)}
      />
      <CheckboxField
        label={t('cornerstone')}
        hint={t('cornerstoneHint')}
        checked={values.cornerstone}
        onChange={(checked) => set('cornerstone', checked)}
      />

      <div>
        <Label htmlFor="seo-canonical">{t('canonical')}</Label>
        <Input
          id="seo-canonical"
          type="url"
          inputMode="url"
          value={values.canonicalUrl}
          maxLength={500}
          placeholder={context.publicUrl}
          onChange={(event) => set('canonicalUrl', event.target.value)}
        />
        <FieldHint>{t('canonicalHint')}</FieldHint>
      </div>

      <div>
        <Label htmlFor="seo-breadcrumb">{t('breadcrumbTitle')}</Label>
        <Input
          id="seo-breadcrumb"
          value={values.breadcrumbTitle}
          maxLength={120}
          placeholder={context.vars.title ?? ''}
          onChange={(event) => set('breadcrumbTitle', event.target.value)}
        />
        <FieldHint>{t('breadcrumbTitleHint')}</FieldHint>
      </div>

      <div>
        <Label htmlFor="seo-schema">{t('schemaType')}</Label>
        <NativeSelect
          id="seo-schema"
          value={values.schemaType}
          onChange={(event) => set('schemaType', event.target.value)}
        >
          <option value="">
            {t('schemaDefault', {
              type: ts(context.defaultSchemaType as (typeof SCHEMA_TYPES)[number]),
            })}
          </option>
          {SCHEMA_TYPES.map((type) => (
            <option key={type} value={type}>
              {ts(type)}
            </option>
          ))}
        </NativeSelect>
        <FieldHint>{t('schemaTypeHint')}</FieldHint>
      </div>

      <details className="rounded-xl border border-line bg-cream/60 px-3 py-2.5">
        <summary className="cursor-pointer text-sm font-medium text-ink">
          {t('advancedRobots')}
        </summary>
        <div className="mt-3 space-y-3">
          <CheckboxField
            label={t('noarchive')}
            checked={advanced.noarchive}
            onChange={(checked) => setAdvanced({ noarchive: checked })}
          />
          <CheckboxField
            label={t('nosnippet')}
            checked={advanced.nosnippet}
            onChange={(checked) => setAdvanced({ nosnippet: checked })}
          />
          <CheckboxField
            label={t('noimageindex')}
            checked={advanced.noimageindex}
            onChange={(checked) => setAdvanced({ noimageindex: checked })}
          />
          <div className="grid gap-3 sm:grid-cols-3">
            <div>
              <Label htmlFor="seo-max-snippet">{t('maxSnippet')}</Label>
              <Input
                id="seo-max-snippet"
                type="number"
                min={-1}
                value={advanced.maxSnippet ?? ''}
                onChange={(event) => setAdvanced({ maxSnippet: numberOrNull(event.target.value) })}
              />
            </div>
            <div>
              <Label htmlFor="seo-max-image">{t('maxImagePreview')}</Label>
              <NativeSelect
                id="seo-max-image"
                value={advanced.maxImagePreview ?? ''}
                onChange={(event) =>
                  setAdvanced({
                    maxImagePreview:
                      event.target.value === 'none' ||
                      event.target.value === 'standard' ||
                      event.target.value === 'large'
                        ? event.target.value
                        : null,
                  })
                }
              >
                <option value="">{t('notSet')}</option>
                <option value="none">none</option>
                <option value="standard">standard</option>
                <option value="large">large</option>
              </NativeSelect>
            </div>
            <div>
              <Label htmlFor="seo-max-video">{t('maxVideoPreview')}</Label>
              <Input
                id="seo-max-video"
                type="number"
                min={-1}
                value={advanced.maxVideoPreview ?? ''}
                onChange={(event) =>
                  setAdvanced({ maxVideoPreview: numberOrNull(event.target.value) })
                }
              />
            </div>
          </div>
          <FieldHint>{t('maxHint')}</FieldHint>
        </div>
      </details>

      <div>
        <Label htmlFor="seo-overrides">{t('schemaOverrides')}</Label>
        <Textarea
          id="seo-overrides"
          rows={4}
          spellCheck={false}
          className="font-mono text-xs"
          value={values.schemaOverrides}
          placeholder='{ "areaServed": "Sayulita" }'
          aria-invalid={!overridesValid}
          onChange={(event) => set('schemaOverrides', event.target.value)}
        />
        {overridesValid ? (
          <FieldHint>{t('schemaOverridesHint')}</FieldHint>
        ) : (
          <p role="alert" className="mt-1.5 text-xs font-medium text-danger">
            {t('schemaOverridesInvalid')}
          </p>
        )}
      </div>
    </>
  );
}

// ---- Sugerencias de enlaces internos ------------------------------------------------------------------------------

function LinkSuggestions({
  initialQuery,
  locale,
}: {
  initialQuery: string;
  locale: SeoEditorContext['locale'];
}) {
  const t = useTranslations('seo.editor');
  const errorMessage = useErrorMessage();
  const [query, setQuery] = useState(initialQuery);
  const [results, setResults] = useState<readonly LinkSuggestion[] | null>(null);
  const [pending, startTransition] = useTransition();

  const search = () =>
    startTransition(async () => {
      const result = await suggestLinksAction(query, locale);
      if (result.ok) setResults(result.value);
      else toast.error(errorMessage(result.code, result.reason));
    });

  const copy = async (path: string) => {
    try {
      await navigator.clipboard.writeText(path.replace(/^\/(es|en)(?=\/|$)/, '') || '/');
      toast.success(t('linkCopied'));
    } catch {
      toast.error(t('linkCopyFailed'));
    }
  };

  return (
    <div className="space-y-3">
      <div className="flex gap-2">
        <Input
          value={query}
          aria-label={t('linkSearch')}
          placeholder={t('linkSearchPlaceholder')}
          onChange={(event) => setQuery(event.target.value)}
          onKeyDown={(event) => {
            if (event.key === 'Enter') {
              event.preventDefault();
              search();
            }
          }}
        />
        <Button
          type="button"
          variant="secondary"
          onClick={search}
          disabled={pending || query.trim().length < 2}
        >
          {pending ? (
            <Loader2 className="animate-spin" aria-hidden="true" />
          ) : (
            <Search aria-hidden="true" />
          )}
          <span className="sr-only sm:not-sr-only">{t('linkSearchButton')}</span>
        </Button>
      </div>
      {results && results.length === 0 && <p className="text-sm text-stone">{t('linkNone')}</p>}
      {results && results.length > 0 && (
        <ul className="divide-y divide-line rounded-xl border border-line">
          {results.map((link) => (
            <li key={link.path} className="flex items-center gap-3 px-3 py-2.5">
              <div className="min-w-0 flex-1">
                <p className="truncate text-sm font-medium text-ink">{link.title}</p>
                <p className="truncate text-xs text-stone">
                  {t(`linkTypes.${link.type}`)} · {link.path}
                </p>
              </div>
              <Button
                type="button"
                variant="ghost"
                size="icon-sm"
                aria-label={t('copyLink', { title: link.title })}
                onClick={() => void copy(link.path)}
              >
                <Copy aria-hidden="true" />
              </Button>
            </li>
          ))}
        </ul>
      )}
      <FieldHint>{t('linkHint')}</FieldHint>
    </div>
  );
}
