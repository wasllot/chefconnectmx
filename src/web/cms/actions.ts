'use server';

import { updateTag } from 'next/cache';
import { z } from 'zod';
import type { CmsGateway } from '@/application/ports/cms';
import {
  CMS_TAGS,
  CMS_TEMPLATES,
  type CmsMediaRef,
  type CmsPageDetail,
  type CmsPageVersion,
  type CmsPublishResult,
  type CmsSaveDraftResult,
  type CmsVersionSummary,
} from '@/application/read-models/cms';
import type { CmsDynamicData } from '@/components/cms/blocks/context';
import { LOCALES, type Locale } from '@/domain/shared/types';
import { getContainer } from '@/infrastructure/container';
import { cmsAccess } from './access';
import { failure, fromDomainError, success, type ActionResult } from './action-result';
import { checkContent, toEnvelope } from './content';
import { dynamicNeeds, loadDynamicData } from './dynamic-data';
import { mediaRefsFor } from './media-ref';
import { checkPagePath } from './paths';
import { STARTER_PATHS, buildStarter, isStarterKey } from './starter';

/**
 * Server Actions del editor de páginas. Cada una verifica por sí misma la sesión y el rol (`editor` o `admin`), valida su
 * entrada con zod y habla con la API solo por el contenedor; el token de la sesión nunca llega al navegador.
 */

const pageId = z.string().min(1).max(64);
const locale = z.enum(LOCALES);
const versionNo = z.number().int().min(1).max(1_000_000);

/** Invalida al instante (lectura de lo propio) lo público de una página y su sitemap. La API avisa igual por su cola. */
function expirePage(detail: CmsPageDetail | null, extra: readonly string[] = []) {
  if (!detail) return;
  const { page } = detail;
  const tags = new Set([
    CMS_TAGS.path(page.locale, page.path),
    CMS_TAGS.sitemap,
    // Su hreflang cambia en las traducciones publicadas.
    ...detail.translations.map((tr) => CMS_TAGS.path(tr.locale, tr.path)),
    ...extra,
  ]);
  for (const tag of tags) updateTag(tag);
}

async function withPage<T>(
  id: unknown,
  run: (cms: CmsGateway, id: string) => Promise<ActionResult<T>>,
): Promise<ActionResult<T>> {
  const access = await cmsAccess();
  if (!access.ok) return access.result;
  const parsed = pageId.safeParse(id);
  if (!parsed.success) return failure('validation_failed');
  try {
    return await run(access.cms, parsed.data);
  } catch (error) {
    // Fallo técnico (API caída o lenta): el editor lo muestra como error y conserva lo escrito.
    if (isRedirectOrNotFound(error)) throw error;
    console.error('[cms] acción de página fallida', error);
    return failure('invariant_violation', 'generic');
  }
}

/** Las señales de Next (`redirect`, `notFound`) no son fallos: se dejan pasar. */
const isRedirectOrNotFound = (error: unknown): boolean =>
  typeof error === 'object' &&
  error !== null &&
  'digest' in error &&
  typeof (error as { digest: unknown }).digest === 'string' &&
  /^(NEXT_REDIRECT|NEXT_HTTP_ERROR_FALLBACK)/.test((error as { digest: string }).digest);

// ---- Crear ----------------------------------------------------------------------------------------------------------

const createSchema = z.object({
  locale,
  path: z.string().max(200),
  title: z.string().trim().min(1).max(200),
  template: z.enum(CMS_TEMPLATES).optional(),
  translationGroupId: z.string().max(64).optional(),
});

export async function createPageAction(
  input: z.input<typeof createSchema>,
): Promise<ActionResult<{ pageId: string }>> {
  const access = await cmsAccess();
  if (!access.ok) return access.result;
  const parsed = createSchema.safeParse(input);
  if (!parsed.success) return failure('validation_failed', 'invalid_title');
  const path = checkPagePath(parsed.data.path);
  if (!path.ok) {
    return failure('validation_failed', path.reason, path.segment ? { segment: path.segment } : {});
  }
  const result = await access.cms.createPage({ ...parsed.data, path: path.path });
  return result.ok ? success({ pageId: result.value.pageId }) : fromDomainError(result.error);
}

/**
 * «Crear desde el diseño actual»: arma el contenido equivalente a la página en código y lo guarda como **borrador** de una
 * página nueva en su ruta (la pública no cambia hasta publicar). Si la ruta ya tiene página, devuelve `path_taken`.
 */
export async function createFromStarterAction(
  rawLocale: unknown,
  rawKey: unknown,
): Promise<ActionResult<{ pageId: string }>> {
  const access = await cmsAccess();
  if (!access.ok) return access.result;
  const lang = locale.safeParse(rawLocale);
  if (!lang.success || !isStarterKey(rawKey)) return failure('validation_failed');

  const { rules, config } = await getContainer();
  const starter = await buildStarter(rawKey, {
    locale: lang.data,
    rules,
    supportEmail: config.env.SUPPORT_EMAIL,
  });
  const created = await access.cms.createPage({
    locale: lang.data,
    path: STARTER_PATHS[rawKey],
    title: starter.title,
    template: starter.template,
  });
  if (!created.ok) return fromDomainError(created.error);

  const detail = await access.cms.getPage(created.value.pageId);
  const content = checkContent(toEnvelope(starter.puck));
  if (!content.ok) return failure('validation_failed', 'invalid_content', {}, content.issues);
  const saved = await access.cms.saveDraft(created.value.pageId, {
    content: content.content,
    baseVersionNo: detail?.page.latestVersionNo ?? 0,
    autosave: false,
    note: 'Creada desde el diseño actual',
  });
  if (!saved.ok) return fromDomainError(saved.error);
  return success({ pageId: created.value.pageId });
}

// ---- Editar ---------------------------------------------------------------------------------------------------------

export async function saveDraftAction(
  id: string,
  content: unknown,
  baseVersionNo: number,
  autosave: boolean,
): Promise<ActionResult<CmsSaveDraftResult>> {
  return withPage(id, async (cms, page) => {
    if (!Number.isInteger(baseVersionNo) || baseVersionNo < 0) return failure('validation_failed');
    const checked = checkContent(content);
    if (!checked.ok) return failure('validation_failed', 'invalid_content', {}, checked.issues);
    const result = await cms.saveDraft(page, {
      content: checked.content,
      baseVersionNo,
      autosave: autosave === true,
    });
    return result.ok ? success(result.value) : fromDomainError(result.error);
  });
}

const settingsSchema = z.object({
  title: z.string().trim().min(1).max(200).optional(),
  path: z.string().max(200).optional(),
  template: z.enum(CMS_TEMPLATES).optional(),
});

export async function updatePageAction(
  id: string,
  input: z.input<typeof settingsSchema>,
): Promise<ActionResult<{ redirectCreated: boolean; path: string | null }>> {
  return withPage(id, async (cms, page) => {
    const parsed = settingsSchema.safeParse(input);
    if (!parsed.success) return failure('validation_failed', 'invalid_title');
    let path: string | undefined;
    if (parsed.data.path !== undefined) {
      const checked = checkPagePath(parsed.data.path);
      if (!checked.ok) {
        return failure(
          'validation_failed',
          checked.reason,
          checked.segment ? { segment: checked.segment } : {},
        );
      }
      path = checked.path;
    }
    const before = await cms.getPage(page);
    const result = await cms.updatePage(page, { ...parsed.data, ...(path ? { path } : {}) });
    if (!result.ok) return fromDomainError(result.error);
    if (before && path && path !== before.page.path) {
      // La ruta vieja ahora redirige y la nueva se publica.
      expirePage(before, [CMS_TAGS.path(before.page.locale, path)]);
    }
    return success({ redirectCreated: result.value.redirectCreated, path: path ?? null });
  });
}

const publishSchema = z.object({
  versionNo: versionNo.optional(),
  publishAt: z.iso.datetime({ offset: true }).nullable().optional(),
  unpublishAt: z.iso.datetime({ offset: true }).nullable().optional(),
});

export async function publishAction(
  id: string,
  input: z.input<typeof publishSchema>,
): Promise<ActionResult<CmsPublishResult>> {
  return withPage(id, async (cms, page) => {
    const parsed = publishSchema.safeParse(input);
    if (!parsed.success) return failure('validation_failed', 'invalid_schedule');
    const result = await cms.publish(page, parsed.data);
    if (!result.ok) return fromDomainError(result.error);
    expirePage(await cms.getPage(page));
    return success(result.value);
  });
}

export async function unpublishAction(id: string): Promise<ActionResult<null>> {
  return withPage(id, async (cms, page) => {
    const detail = await cms.getPage(page);
    const result = await cms.unpublish(page);
    if (!result.ok) return fromDomainError(result.error);
    expirePage(detail);
    return success(null);
  });
}

export async function archivePageAction(id: string): Promise<ActionResult<null>> {
  return withPage(id, async (cms, page) => {
    const detail = await cms.getPage(page);
    const result = await cms.archivePage(page);
    if (!result.ok) return fromDomainError(result.error);
    expirePage(detail);
    return success(null);
  });
}

export async function restoreVersionAction(
  id: string,
  number: number,
): Promise<ActionResult<{ versionNo: number; version: CmsPageVersion | null }>> {
  return withPage(id, async (cms, page) => {
    const parsed = versionNo.safeParse(number);
    if (!parsed.success) return failure('validation_failed');
    const result = await cms.restore(page, parsed.data);
    if (!result.ok) return fromDomainError(result.error);
    const version = await cms.getVersion(page, result.value.versionNo);
    return success({ versionNo: result.value.versionNo, version });
  });
}

export async function listVersionsAction(
  id: string,
): Promise<ActionResult<readonly CmsVersionSummary[]>> {
  return withPage(id, async (cms, page) => success(await cms.listVersions(page, { limit: 100 })));
}

export async function getVersionAction(
  id: string,
  number: number,
): Promise<ActionResult<CmsPageVersion>> {
  return withPage(id, async (cms, page) => {
    const parsed = versionNo.safeParse(number);
    if (!parsed.success) return failure('validation_failed');
    const version = await cms.getVersion(page, parsed.data);
    return version ? success(version) : failure('not_found');
  });
}

/** Detalle fresco de la página (tras un conflicto de versión: «recargar»). */
export async function reloadPageAction(
  id: string,
): Promise<ActionResult<{ detail: CmsPageDetail; media: Record<string, CmsMediaRef> }>> {
  return withPage(id, async (cms, page) => {
    const detail = await cms.getPage(page);
    if (!detail) return failure('not_found');
    return success({ detail, media: await mediaRefsFor(cms, detail.draft, detail.page.locale) });
  });
}

/**
 * Enlace de vista previa: token firmado de la API (≤ 30 min) que entra por `/api/draft` de **este** front (la URL de la API
 * puede apuntar a otro host configurado; aquí se arma relativa al sitio actual).
 */
export async function previewLinkAction(id: string): Promise<ActionResult<{ url: string }>> {
  return withPage(id, async (cms, page) => {
    const result = await cms.previewToken(page, { ttlMinutes: 30 });
    if (!result.ok) return fromDomainError(result.error);
    return success({ url: `/api/draft?token=${encodeURIComponent(result.value.token)}` });
  });
}

export async function translatePageAction(
  id: string,
  target: unknown,
): Promise<ActionResult<{ pageId: string }>> {
  return withPage(id, async (cms, page) => {
    const lang = locale.safeParse(target);
    if (!lang.success) return failure('validation_failed', 'same_locale');
    const result = await cms.translatePage(page, lang.data);
    return result.ok ? success(result.value) : fromDomainError(result.error);
  });
}

// ---- Datos del lienzo -----------------------------------------------------------------------------------------------

const needsSchema = z.object({
  blocks: z
    .array(z.object({ type: z.string().max(40), props: z.record(z.string(), z.unknown()) }))
    .max(600),
  locale,
});

/** Datos de los bloques dinámicos para el lienzo del editor (los mismos que se pintan en el sitio). */
export async function editorDataAction(input: {
  blocks: ReadonlyArray<{ type: string; props: Record<string, unknown> }>;
  locale: Locale;
}): Promise<ActionResult<CmsDynamicData>> {
  const access = await cmsAccess();
  if (!access.ok) return access.result;
  const parsed = needsSchema.safeParse(input);
  if (!parsed.success) return failure('validation_failed');
  const blocks = parsed.data.blocks.map((b) => ({ type: b.type, props: { id: '', ...b.props } }));
  return success(await loadDynamicData(dynamicNeeds(blocks), parsed.data.locale));
}
