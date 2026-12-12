'use server';

import { refresh } from 'next/cache';
import { z } from 'zod';
import {
  SEO_ENTITY_TYPES,
  SCHEMA_TYPES,
  type LinkSuggestion,
  type RedirectTrace,
  type RedirectImportReport,
  type SeoEntityType,
  type SeoTemplateInput,
} from '@/application/read-models/seo-admin';
import { REDIRECT_MATCH_TYPES, REDIRECT_STATUS_CODES } from '@/domain/seo/redirects';
import { DomainError, type ErrorCode } from '@/domain/shared/errors';
import { err } from '@/domain/shared/result';
import { LOCALES, type Locale } from '@/domain/shared/types';
import { getContainer } from '@/infrastructure/container';
import { backWith, failWith, field, fileField } from '../flash';
import { mediaUrl, siteUrl } from '../site';
import { seoActionUser } from './access';
import { buildEditorContext } from './editor-context';
import {
  toChanges,
  toFormValues,
  type SeoEditorContext,
  type SeoFormValues,
  type SharePreviewImage,
} from './form';

/**
 * Acciones del módulo SEO. Como toda Server Action del proyecto, cada una verifica la sesión y el rol por su cuenta
 * (editor o admin; plantillas y ajustes, solo admin) y la API vuelve a autorizar. Las que usa el editor (panel del
 * builder y SEO de entidades) devuelven un resultado; las de las tablas redirigen con `?ok=` / `?error=`.
 */

export type SeoActionResult<T = null> =
  | { readonly ok: true; readonly value: T }
  | {
      readonly ok: false;
      readonly code: ErrorCode;
      /** Motivo de la API (`details.reason`: `redirect_loop`, `invalid_canonical`…). */
      readonly reason: string | null;
      /** Campo señalado por la API (`details.fields`). */
      readonly field: string | null;
    };

const fail = (code: ErrorCode, reason: string | null = null, fieldName: string | null = null) =>
  ({ ok: false, code, reason, field: fieldName }) as const;

function fromError(error: DomainError) {
  const reason = typeof error.details['reason'] === 'string' ? error.details['reason'] : null;
  const fields = error.details['fields'];
  const fieldName =
    fields && typeof fields === 'object' ? (Object.keys(fields as object)[0] ?? null) : null;
  return fail(error.code, reason, fieldName);
}

/** Corre una operación con la API y convierte los fallos técnicos en un error genérico (sin lanzar al navegador). */
async function guarded<T>(work: () => Promise<SeoActionResult<T>>): Promise<SeoActionResult<T>> {
  try {
    return await work();
  } catch (error) {
    if (error instanceof DomainError) return fromError(error);
    const { logger } = await getContainer();
    logger.error('seo.action_failed', {
      error: error instanceof Error ? error.message : String(error),
    });
    return fail('invariant_violation', 'api_unavailable');
  }
}

/** Resultado de un fallo técnico para las acciones que redirigen (`?error=invariant_violation`). */
const apiDown = () => err(new DomainError('invariant_violation'));

async function gateway() {
  const { seo } = await getContainer();
  return seo;
}

const localeSchema = z.enum(LOCALES);
const entityTypeSchema = z.enum(SEO_ENTITY_TYPES);
const entityIdSchema = z.string().trim().min(1).max(64);
/** Id de una fila del monitor de 404 (la API usa enteros autoincrementales). */
const notFoundIdSchema = z.string().regex(/^[0-9A-Za-z-]{1,64}$/);

// ---- Editor SEO (panel del builder y entidades) ---------------------------------------------------------------------

export interface PageSeoData {
  readonly values: SeoFormValues;
  readonly context: SeoEditorContext;
  readonly page: {
    readonly title: string;
    readonly status: string;
    readonly publicPath: string;
    readonly translations: ReadonlyArray<{ readonly locale: Locale; readonly status: string }>;
  };
  readonly canEditTemplates: boolean;
}

/** Datos para el panel SEO de una página del builder. */
export async function loadPageSeoAction(
  pageId: string,
  locale: Locale,
): Promise<SeoActionResult<PageSeoData>> {
  const user = await seoActionUser();
  if (!user) return fail('forbidden');
  if (!entityIdSchema.safeParse(pageId).success || !localeSchema.safeParse(locale).success) {
    return fail('validation_failed');
  }
  const seo = await gateway();
  return guarded(async () => {
    const [meta, page] = await Promise.all([
      seo.getMeta('page', pageId, locale),
      seo.pageContext(pageId),
    ]);
    if (!meta || !page) return fail('not_found');
    const publicPath = page.publicPath || `/${locale}${page.path === '/' ? '' : page.path}`;
    const context = await buildEditorContext({
      seo,
      user,
      entityType: 'page',
      entityId: pageId,
      locale,
      meta,
      publicPath,
      vars: { title: page.title, page: '' },
    });
    return {
      ok: true,
      value: {
        values: toFormValues(meta),
        context,
        page: {
          title: page.title,
          status: page.status,
          publicPath,
          translations: page.translations.map((t) => ({ locale: t.locale, status: t.status })),
        },
        canEditTemplates: user.role === 'admin',
      },
    };
  });
}

const analysisSchema = z.object({
  scoreSeo: z.number().int().min(0).max(100).nullable(),
  scoreReadability: z.number().int().min(0).max(100).nullable(),
  snapshot: z.record(z.string(), z.unknown()).nullable(),
});

const formSchema = z.object({
  seoTitle: z.string().max(160),
  metaDescription: z.string().max(320),
  focusKeyphrase: z.string().max(100),
  relatedKeyphrases: z.array(z.string().max(100)).max(4),
  canonicalUrl: z.string().max(500),
  robotsIndex: z.boolean(),
  robotsFollow: z.boolean(),
  robotsAdvanced: z.object({
    noarchive: z.boolean(),
    nosnippet: z.boolean(),
    noimageindex: z.boolean(),
    maxSnippet: z.number().int().min(-1).max(10_000).nullable(),
    maxImagePreview: z.enum(['none', 'standard', 'large']).nullable(),
    maxVideoPreview: z.number().int().min(-1).max(100_000).nullable(),
  }),
  ogTitle: z.string().max(160),
  ogDescription: z.string().max(320),
  ogImageMediaId: z.string().max(36).nullable(),
  twitterCard: z.enum(['summary', 'summary_large_image']),
  schemaType: z.union([z.enum(SCHEMA_TYPES), z.literal('')]),
  schemaOverrides: z.string().max(16_000),
  breadcrumbTitle: z.string().max(120),
  cornerstone: z.boolean(),
  sitemapInclude: z.boolean(),
});

/** Guarda los metadatos SEO de una página o entidad, con los puntajes y la instantánea del análisis. */
export async function saveSeoMetaAction(
  entityType: SeoEntityType,
  entityId: string,
  locale: Locale,
  values: SeoFormValues,
  analysis: z.infer<typeof analysisSchema>,
): Promise<SeoActionResult<{ readonly values: SeoFormValues; readonly savedAt: string }>> {
  const user = await seoActionUser();
  if (!user) return fail('forbidden');
  const type = entityTypeSchema.safeParse(entityType);
  const id = entityIdSchema.safeParse(entityId);
  const lang = localeSchema.safeParse(locale);
  const form = formSchema.safeParse(values);
  const scores = analysisSchema.safeParse(analysis);
  if (!type.success || !id.success || !lang.success || !scores.success)
    return fail('validation_failed');
  if (!form.success) {
    return fail('validation_failed', 'too_long', String(form.error.issues[0]?.path[0] ?? ''));
  }
  const changes = toChanges(form.data);
  if (!changes) return fail('validation_failed', 'invalid_schema_overrides', 'schemaOverrides');
  const seo = await gateway();
  return guarded(async () => {
    const result = await seo.saveMeta(type.data, id.data, lang.data, {
      ...changes,
      scoreSeo: scores.data.scoreSeo,
      scoreReadability: scores.data.scoreReadability,
      analysisSnapshot: scores.data.snapshot,
    });
    if (!result.ok) return fromError(result.error);
    return {
      ok: true,
      value: {
        values: toFormValues(result.value),
        savedAt: (result.value.updatedAt ?? new Date()).toISOString(),
      },
    };
  });
}

/** Cuántas otras páginas o entidades usan la frase clave (comprobación «frase clave ya usada»). */
export async function keyphraseUsageAction(
  entityType: SeoEntityType,
  entityId: string,
  locale: Locale,
  keyphrase: string,
): Promise<SeoActionResult<{ readonly count: number; readonly labels: readonly string[] }>> {
  const user = await seoActionUser();
  if (!user) return fail('forbidden');
  const phrase = keyphrase.trim().slice(0, 100);
  if (!phrase) return { ok: true, value: { count: 0, labels: [] } };
  const seo = await gateway();
  return guarded(async () => {
    const usage = await seo.keyphraseUsage(phrase, locale, { entityType, entityId });
    return {
      ok: true,
      value: { count: usage.length, labels: usage.map((u) => u.label).slice(0, 5) },
    };
  });
}

/** Sugerencias de enlaces internos (páginas y catálogo) por texto. */
export async function suggestLinksAction(
  q: string,
  locale: Locale,
): Promise<SeoActionResult<readonly LinkSuggestion[]>> {
  const user = await seoActionUser();
  if (!user) return fail('forbidden');
  const query = q.trim().slice(0, 100);
  if (query.length < 2) return { ok: true, value: [] };
  const seo = await gateway();
  return guarded(async () => ({ ok: true, value: await seo.suggestLinks(query, locale, 8) }));
}

/** URL y medidas de una imagen de la biblioteca (vista previa de compartir). */
export async function mediaPreviewAction(
  mediaId: string,
): Promise<SeoActionResult<SharePreviewImage | null>> {
  const user = await seoActionUser();
  if (!user) return fail('forbidden');
  if (!entityIdSchema.safeParse(mediaId).success) return fail('validation_failed');
  const seo = await gateway();
  return guarded(async () => {
    const info = await seo.mediaInfo(mediaId);
    if (!info) return { ok: true, value: null };
    const raw = mediaUrl(info.path);
    const url = raw && !/^https?:/i.test(raw) ? `${siteUrl()}${raw}` : raw;
    return {
      ok: true,
      value: url
        ? { mediaId, url, width: info.width, height: info.height, sizeBytes: info.sizeBytes }
        : null,
    };
  });
}

/** Títulos repetidos según la auditoría de la API (para «título único»). */
export async function duplicateTitlesAction(): Promise<
  SeoActionResult<NonNullable<SeoEditorContext['duplicateTitles']>>
> {
  const user = await seoActionUser();
  if (!user) return fail('forbidden');
  const seo = await gateway();
  return guarded(async () => {
    const audit = await seo.audit();
    return {
      ok: true,
      value: audit.duplicateTitles.map((group) => ({
        value: group.value,
        items: group.items.map((item) => ({
          entityType: item.entityType,
          entityId: item.entityId,
          locale: item.locale,
        })),
      })),
    };
  });
}

// ---- Plantillas y ajustes (solo admin) ------------------------------------------------------------------------------

const templateSchema = z.object({
  entityType: entityTypeSchema,
  locale: localeSchema,
  titleTpl: z.string().trim().min(1).max(300),
  descriptionTpl: z.string().max(500).nullable(),
  ogTitleTpl: z.string().max(300).nullable(),
  ogDescriptionTpl: z.string().max(500).nullable(),
  robotsDefault: z.object({ index: z.boolean(), follow: z.boolean() }),
  schemaType: z.enum(SCHEMA_TYPES),
});

export async function saveTemplatesAction(
  templates: readonly SeoTemplateInput[],
): Promise<SeoActionResult> {
  const user = await seoActionUser({ adminOnly: true });
  if (!user) return fail('forbidden');
  const parsed = z.array(templateSchema).min(1).max(10).safeParse(templates);
  if (!parsed.success) {
    return fail(
      'validation_failed',
      'invalid_template',
      String(parsed.error.issues[0]?.path.at(-1) ?? ''),
    );
  }
  const seo = await gateway();
  return guarded(async () => {
    const empty = (text: string | null) => (text && text.trim() ? text.trim() : null);
    const result = await seo.saveTemplates(
      parsed.data.map((t) => ({
        ...t,
        descriptionTpl: empty(t.descriptionTpl),
        ogTitleTpl: empty(t.ogTitleTpl),
        ogDescriptionTpl: empty(t.ogDescriptionTpl),
      })),
    );
    return result.ok ? { ok: true, value: null } : fromError(result.error);
  });
}

const settingsSchema = z.object({
  siteName: z.string().trim().min(1).max(60),
  separator: z.string().trim().min(1).max(3),
  defaultOgImageMediaId: z.string().max(36).nullable(),
  organization: z.object({
    name: z.string().max(190),
    legalName: z.string().max(190),
    url: z.string().max(190),
    logoMediaId: z.string().max(36).nullable(),
    sameAs: z.array(z.string().trim().max(300)).max(10),
    email: z.string().max(190),
    phone: z.string().max(190),
  }),
  robotsTxt: z.string().max(5_000),
  llmsTxt: z.string().max(20_000),
  verification: z.record(z.string().regex(/^[a-z]{2,20}$/), z.string().max(120)),
});

export async function saveSettingsAction(
  settings: z.infer<typeof settingsSchema>,
): Promise<SeoActionResult> {
  const user = await seoActionUser({ adminOnly: true });
  if (!user) return fail('forbidden');
  const parsed = settingsSchema.safeParse(settings);
  if (!parsed.success) {
    return fail(
      'validation_failed',
      'invalid_setting',
      parsed.error.issues[0]?.path.join('.') ?? null,
    );
  }
  const seo = await gateway();
  return guarded(async () => {
    const result = await seo.saveSettings({
      ...parsed.data,
      organization: {
        ...parsed.data.organization,
        sameAs: parsed.data.organization.sameAs.filter(Boolean),
      },
    });
    return result.ok ? { ok: true, value: null } : fromError(result.error);
  });
}

// ---- Redirecciones --------------------------------------------------------------------------------------------------

export interface RedirectFormState {
  readonly status: 'idle' | 'saved' | 'error';
  readonly code?: ErrorCode;
  readonly reason?: string | null;
  readonly field?: string | null;
  /** Cambia en cada envío (para que el formulario sepa que hubo una respuesta nueva). */
  readonly at?: number;
}

const redirectSchema = z
  .object({
    id: z.union([z.uuid(), z.literal('')]),
    source: z.string().trim().min(1).max(255),
    target: z.string().trim().max(500),
    statusCode: z.coerce
      .number()
      .refine((code) => (REDIRECT_STATUS_CODES as readonly number[]).includes(code)),
    matchType: z.enum(REDIRECT_MATCH_TYPES),
    preserveQuery: z.boolean(),
    isActive: z.boolean(),
    note: z.string().trim().max(500),
  })
  .refine((v) => v.target !== '' || v.statusCode === 410 || v.statusCode === 451, {
    path: ['target'],
  });

/** Crea o edita una redirección (formulario con errores de campo: bucle, duplicado, expresión inválida…). */
export async function saveRedirectAction(
  _previous: RedirectFormState,
  formData: FormData,
): Promise<RedirectFormState> {
  const at = Date.now();
  const user = await seoActionUser();
  if (!user) return { status: 'error', code: 'forbidden', at };
  const parsed = redirectSchema.safeParse({
    id: field(formData, 'id'),
    source: field(formData, 'source'),
    target: field(formData, 'target'),
    statusCode: field(formData, 'statusCode') || '301',
    matchType: field(formData, 'matchType') || 'exact',
    preserveQuery: formData.get('preserveQuery') === 'on',
    isActive: formData.get('isActive') === 'on',
    note: field(formData, 'note'),
  });
  if (!parsed.success) {
    const fieldName = String(parsed.error.issues[0]?.path[0] ?? '');
    return {
      status: 'error',
      code: 'validation_failed',
      reason:
        fieldName === 'target'
          ? 'invalid_target'
          : fieldName === 'source'
            ? 'invalid_source'
            : null,
      field: fieldName,
      at,
    };
  }
  const seo = await gateway();
  const { id, ...data } = parsed.data;
  const input = {
    ...data,
    target: data.statusCode === 410 || data.statusCode === 451 ? '' : data.target,
    note: data.note || null,
  };
  const result = await guarded<null>(async () => {
    const saved = id ? await seo.updateRedirect(id, input) : await seo.createRedirect(input);
    return saved.ok ? { ok: true, value: null } : fromError(saved.error);
  });
  if (!result.ok) {
    return { status: 'error', code: result.code, reason: result.reason, field: result.field, at };
  }
  refresh();
  return { status: 'saved', at };
}

/** Activa o desactiva una redirección. */
export async function toggleRedirectAction(
  locale: Locale,
  id: string,
  active: boolean,
): Promise<void> {
  const path = '/admin/seo/redirects';
  const user = await seoActionUser();
  if (!user) failWith(locale, path, 'forbidden');
  if (!z.uuid().safeParse(id).success) failWith(locale, path, 'validation_failed');
  const seo = await gateway();
  const result = await seo.updateRedirect(id, { isActive: active }).catch(() => null);
  backWith(locale, path, result ?? apiDown(), 'saved');
}

export async function deleteRedirectAction(locale: Locale, id: string): Promise<void> {
  const path = '/admin/seo/redirects';
  const user = await seoActionUser();
  if (!user) failWith(locale, path, 'forbidden');
  if (!z.uuid().safeParse(id).success) failWith(locale, path, 'validation_failed');
  const seo = await gateway();
  const result = await seo.deleteRedirect(id).catch(() => null);
  backWith(locale, path, result ?? apiDown(), 'removed');
}

export interface ImportState {
  readonly status: 'idle' | 'done' | 'error';
  readonly report?: RedirectImportReport;
  readonly code?: ErrorCode;
  readonly reason?: string | null;
  readonly at?: number;
}

/** Importa redirecciones desde CSV (la API valida cada fila con las mismas reglas que una manual). */
export async function importRedirectsAction(
  _previous: ImportState,
  formData: FormData,
): Promise<ImportState> {
  const at = Date.now();
  const user = await seoActionUser();
  if (!user) return { status: 'error', code: 'forbidden', at };
  const file = await fileField(formData, 'file');
  if (!file) return { status: 'error', code: 'validation_failed', reason: 'empty_csv', at };
  if (file.data.byteLength > 2 * 1024 * 1024) {
    return { status: 'error', code: 'upload_invalid', reason: 'file_too_large', at };
  }
  const seo = await gateway();
  const result = await guarded(async () => {
    const imported = await seo.importRedirects({
      fileName: file.fileName || 'redirecciones.csv',
      contentType: 'text/csv',
      data: file.data,
    });
    return imported.ok ? { ok: true as const, value: imported.value } : fromError(imported.error);
  });
  if (!result.ok) return { status: 'error', code: result.code, reason: result.reason, at };
  refresh();
  return { status: 'done', report: result.value, at };
}

export interface TesterState {
  readonly status: 'idle' | 'done' | 'error';
  readonly path?: string;
  readonly trace?: RedirectTrace;
  readonly code?: ErrorCode;
  readonly at?: number;
}

/** Probador: la cadena de redirecciones de una ruta (y si hay bucle). */
export async function testRedirectAction(
  _previous: TesterState,
  formData: FormData,
): Promise<TesterState> {
  const at = Date.now();
  const user = await seoActionUser();
  if (!user) return { status: 'error', code: 'forbidden', at };
  const path = field(formData, 'path').trim().slice(0, 500);
  const locale = localeSchema.safeParse(field(formData, 'locale'));
  if (!path) return { status: 'error', code: 'validation_failed', at };
  const seo = await gateway();
  const result = await guarded(async () => {
    const trace = await seo.testRedirect(path, locale.success ? locale.data : undefined);
    return trace.ok ? { ok: true as const, value: trace.value } : fromError(trace.error);
  });
  return result.ok
    ? { status: 'done', path, trace: result.value, at }
    : { status: 'error', code: result.code, at };
}

// ---- Monitor de 404 -------------------------------------------------------------------------------------------------

export async function setNotFoundStatusAction(
  locale: Locale,
  rawId: string | number,
  status: 'open' | 'ignored',
): Promise<void> {
  const path = '/admin/seo/not-found';
  const id = String(rawId);
  const user = await seoActionUser();
  if (!user) failWith(locale, path, 'forbidden');
  if (!notFoundIdSchema.safeParse(id).success || !['open', 'ignored'].includes(status)) {
    failWith(locale, path, 'validation_failed');
  }
  const seo = await gateway();
  const result = await seo.setNotFoundStatus(id, status).catch(() => null);
  backWith(locale, path, result ?? apiDown(), 'saved');
}

/** Crea una redirección exacta desde una ruta 404 (formulario con errores de campo). */
export async function redirectNotFoundAction(
  _previous: RedirectFormState,
  formData: FormData,
): Promise<RedirectFormState> {
  const at = Date.now();
  const user = await seoActionUser();
  if (!user) return { status: 'error', code: 'forbidden', at };
  const id = notFoundIdSchema.safeParse(field(formData, 'id'));
  const target = field(formData, 'target').trim();
  const statusCode = Number(field(formData, 'statusCode') || '301');
  if (!id.success || !(REDIRECT_STATUS_CODES as readonly number[]).includes(statusCode)) {
    return { status: 'error', code: 'validation_failed', at };
  }
  if (!target && statusCode !== 410 && statusCode !== 451) {
    return {
      status: 'error',
      code: 'validation_failed',
      reason: 'invalid_target',
      field: 'target',
      at,
    };
  }
  const seo = await gateway();
  const result = await guarded(async () => {
    const created = await seo.redirectNotFound(id.data, target, statusCode);
    return created.ok ? { ok: true as const, value: null } : fromError(created.error);
  });
  if (!result.ok) {
    return { status: 'error', code: result.code, reason: result.reason, field: result.field, at };
  }
  refresh();
  return { status: 'saved', at };
}
