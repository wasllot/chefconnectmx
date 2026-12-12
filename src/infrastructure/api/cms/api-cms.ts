import type {
  CmsGateway,
  CreateCmsPageInput,
  PublishCmsPageInput,
  SaveCmsDraftInput,
  UpdateCmsMediaInput,
  UpdateCmsPageInput,
} from '@/application/ports/cms';
import {
  CMS_CACHE_SECONDS,
  CMS_TAGS,
  type CmsGlobalKey,
  type CmsGlobalState,
  type CmsList,
  type CmsMediaAsset,
  type CmsMediaFolder,
  type CmsMediaQuery,
  type CmsMediaUsage,
  type CmsPageDetail,
  type CmsPageQuery,
  type CmsPageRow,
  type CmsPageVersion,
  type CmsPreviewToken,
  type CmsPublicGlobals,
  type CmsPublishResult,
  type CmsResolution,
  type CmsResolvedPage,
  type CmsSaveDraftResult,
  type CmsVersionKind,
  type CmsVersionSummary,
} from '@/application/read-models/cms';
import type { UploadedFile } from '@/application/uploads';
import type { Result } from '@/domain/shared/result';
import type { Locale } from '@/domain/shared/types';
import { ApiError, unwrap, type ApiClient, type QueryValue } from '../api-client';

const enc = encodeURIComponent;

/** Guardar y publicar validan el contenido y recalculan los usos de medios: pueden tardar más que una lectura. */
const WRITE_TIMEOUT_MS = 45_000;

const isRecord = (value: unknown): value is Record<string, unknown> =>
  typeof value === 'object' && value !== null && !Array.isArray(value);

const outOfContract = (what: string, value: unknown): never => {
  throw new ApiError(
    'invalid_response',
    `Respuesta del CMS fuera de contrato: ${what} (${JSON.stringify(value)?.slice(0, 200)})`,
  );
};

/** `{ items, total }` de un listado del panel. */
function listOf<T>(value: unknown, what: string): CmsList<T> {
  if (!isRecord(value) || !Array.isArray(value['items']) || typeof value['total'] !== 'number') {
    return outOfContract(what, value);
  }
  return { items: value['items'] as T[], total: value['total'] };
}

function arrayOf<T>(value: unknown, what: string): readonly T[] {
  return Array.isArray(value) ? (value as T[]) : outOfContract(what, value);
}

/** Página resuelta: lo mínimo que el render necesita debe venir (contenido, SEO y medios). */
function resolvedPage(value: unknown): CmsResolvedPage {
  if (
    !isRecord(value) ||
    typeof value['id'] !== 'string' ||
    !isRecord(value['content']) ||
    !isRecord(value['seo']) ||
    !isRecord(value['media'] ?? {})
  ) {
    return outOfContract('página resuelta', value);
  }
  const locale = value['locale'] === 'en' ? 'en' : 'es';
  const media = isRecord(value['media']) ? value['media'] : {};
  return {
    ...(value as unknown as CmsResolvedPage),
    media: Object.fromEntries(
      Object.entries(media).map(([id, ref]) => [
        id,
        isRecord(ref)
          ? { ...ref, alt: textIn(ref['alt'], locale), caption: textIn(ref['caption'], locale) }
          : ref,
      ]),
    ) as CmsResolvedPage['media'],
  };
}

/**
 * Texto de un medio en el idioma de la página: la API lo entrega por idioma (`{ es, en }`); si falta en ese idioma se usa
 * el otro. `null` si no hay texto.
 */
function textIn(value: unknown, locale: 'es' | 'en'): string | null {
  if (typeof value === 'string') return value || null;
  if (!isRecord(value)) return null;
  const preferred = value[locale];
  const other = value[locale === 'es' ? 'en' : 'es'];
  const text = typeof preferred === 'string' && preferred.trim() ? preferred : other;
  return typeof text === 'string' && text.trim() ? text : null;
}

/** Orden de los listados del panel: `-updatedAt` (descendente) o `title`. */
const sortParam = (sort: string | undefined, dir: 'asc' | 'desc' | undefined) =>
  sort ? `${dir === 'desc' ? '-' : ''}${sort}` : undefined;

/**
 * CMS vía la API de Laravel (docs/API-CMS.md): páginas, versiones, globales y medios. Las lecturas públicas nunca llevan
 * credenciales; los globales van a la caché de datos de Next con las etiquetas de §6 (`revalidateTag` las invalida al
 * publicar) y la resolución de páginas la guarda la capa web. Las del panel van con el token de la sesión y sin caché.
 */
export class ApiCmsGateway implements CmsGateway {
  constructor(private readonly client: ApiClient) {}

  // ---- Público ------------------------------------------------------------------------------------------------------

  /**
   * Sin caché de `fetch`: esa caché solo guarda respuestas 200 y no reemplaza una página vencida por un 404. Quien la
   * llama guarda la resolución completa con sus etiquetas (src/web/cms/page.ts).
   */
  async resolvePage(locale: Locale, path: string): Promise<CmsResolution> {
    const result = await this.client.request<unknown>('GET', '/cms/pages/resolve', {
      auth: 'none',
      query: { locale, path },
    });
    if (!result.ok) {
      if (result.error.code === 'not_found') return { kind: 'not_found' };
      throw result.error;
    }
    const data = result.value;
    if (isRecord(data) && isRecord(data['redirect'])) {
      const { to, status } = data['redirect'];
      if (typeof to !== 'string' || typeof status !== 'number') {
        return outOfContract('redirección', data);
      }
      return { kind: 'redirect', to, status };
    }
    if (isRecord(data) && 'page' in data) return { kind: 'page', page: resolvedPage(data['page']) };
    return outOfContract('resolución', data);
  }

  async previewPage(token: string): Promise<CmsResolvedPage | null> {
    const result = await this.client.request<unknown>('GET', '/cms/pages/preview', {
      auth: 'none',
      query: { token },
    });
    if (!result.ok) {
      // Token vencido, alterado o página archivada: no hay vista previa (nunca se lanza al visitante).
      if (result.error.code === 'forbidden' || result.error.code === 'not_found') return null;
      throw result.error;
    }
    const data = result.value;
    return isRecord(data) ? resolvedPage(data['page']) : outOfContract('vista previa', data);
  }

  async publicGlobals(locale: Locale): Promise<CmsPublicGlobals> {
    const data = await this.client.read<unknown>('/cms/globals', {
      auth: 'none',
      query: { locale },
      cache: {
        tags: [CMS_TAGS.all, CMS_TAGS.globals, CMS_TAGS.globalsOf(locale)],
        revalidate: CMS_CACHE_SECONDS,
      },
    });
    if (!isRecord(data)) return outOfContract('globales', data);
    return {
      header: data['header'] ?? null,
      footer: data['footer'] ?? null,
      announcement: data['announcement'] ?? null,
      contact: data['contact'] ?? null,
    };
  }

  // ---- Páginas ------------------------------------------------------------------------------------------------------

  async listPages(query: CmsPageQuery): Promise<CmsList<CmsPageRow>> {
    const params: Record<string, QueryValue> = {
      q: query.q?.trim() || undefined,
      status: query.status,
      locale: query.locale,
      template: query.template,
      sort: sortParam(query.sort, query.dir),
      page: query.page,
      perPage: query.perPage,
    };
    return listOf<CmsPageRow>(
      await this.client.read<unknown>('/admin/cms/pages', { query: params }),
      'listado de páginas',
    );
  }

  async getPage(id: string): Promise<CmsPageDetail | null> {
    const data = await this.client.readOrNull<unknown>(`/admin/cms/pages/${enc(id)}`);
    if (data === null) return null;
    if (!isRecord(data) || !isRecord(data['page'])) return outOfContract('detalle de página', data);
    return data as unknown as CmsPageDetail;
  }

  createPage(input: CreateCmsPageInput): Promise<Result<{ readonly pageId: string }>> {
    return this.client.request('POST', '/admin/cms/pages', { json: input });
  }

  updatePage(
    id: string,
    input: UpdateCmsPageInput,
  ): Promise<Result<{ readonly redirectCreated: boolean }>> {
    return this.client.request('PATCH', `/admin/cms/pages/${enc(id)}`, { json: input });
  }

  archivePage(id: string): Promise<Result<null>> {
    return this.client.request('DELETE', `/admin/cms/pages/${enc(id)}`);
  }

  translatePage(id: string, targetLocale: Locale): Promise<Result<{ readonly pageId: string }>> {
    return this.client.request('POST', `/admin/cms/pages/${enc(id)}/translate`, {
      json: { targetLocale },
      // La traducción de la prosa (Claude) puede tardar.
      timeoutMs: 90_000,
    });
  }

  async listVersions(
    id: string,
    options: { readonly kind?: CmsVersionKind; readonly limit?: number } = {},
  ): Promise<readonly CmsVersionSummary[]> {
    return arrayOf<CmsVersionSummary>(
      await this.client.read<unknown>(`/admin/cms/pages/${enc(id)}/versions`, {
        query: { kind: options.kind, limit: options.limit },
      }),
      'historial',
    );
  }

  async getVersion(id: string, versionNo: number): Promise<CmsPageVersion | null> {
    const data = await this.client.readOrNull<unknown>(
      `/admin/cms/pages/${enc(id)}/versions/${versionNo}`,
    );
    if (data === null) return null;
    if (!isRecord(data) || !isRecord(data['content'])) return outOfContract('versión', data);
    return data as unknown as CmsPageVersion;
  }

  saveDraft(id: string, input: SaveCmsDraftInput): Promise<Result<CmsSaveDraftResult>> {
    return this.client.request('PUT', `/admin/cms/pages/${enc(id)}/draft`, {
      timeoutMs: WRITE_TIMEOUT_MS,
      json: {
        content: input.content,
        baseVersionNo: input.baseVersionNo,
        autosave: input.autosave,
        ...(input.note ? { note: input.note } : {}),
      },
    });
  }

  publish(id: string, input: PublishCmsPageInput): Promise<Result<CmsPublishResult>> {
    return this.client.request('POST', `/admin/cms/pages/${enc(id)}/publish`, {
      json: input,
      timeoutMs: WRITE_TIMEOUT_MS,
    });
  }

  unpublish(id: string): Promise<Result<null>> {
    return this.client.request('POST', `/admin/cms/pages/${enc(id)}/unpublish`);
  }

  restore(id: string, versionNo: number): Promise<Result<{ readonly versionNo: number }>> {
    return this.client.request('POST', `/admin/cms/pages/${enc(id)}/restore`, {
      json: { versionNo },
    });
  }

  previewToken(
    id: string,
    options: { readonly ttlMinutes?: number; readonly versionNo?: number } = {},
  ): Promise<Result<CmsPreviewToken>> {
    return this.client.request('POST', `/admin/cms/pages/${enc(id)}/preview-token`, {
      json: options,
    });
  }

  // ---- Globales -----------------------------------------------------------------------------------------------------

  async getGlobal(key: CmsGlobalKey, locale: Locale): Promise<CmsGlobalState | null> {
    const data = await this.client.readOrNull<unknown>(`/admin/cms/globals/${enc(key)}`, {
      query: { locale },
    });
    if (data === null) return null;
    return isRecord(data) ? (data as unknown as CmsGlobalState) : outOfContract('global', data);
  }

  saveGlobal(key: CmsGlobalKey, locale: Locale, content: unknown): Promise<Result<CmsGlobalState>> {
    return this.client.request('PUT', `/admin/cms/globals/${enc(key)}`, {
      json: { locale, content },
    });
  }

  publishGlobal(key: CmsGlobalKey, locale: Locale): Promise<Result<null>> {
    return this.client.request('POST', `/admin/cms/globals/${enc(key)}/publish`, {
      json: { locale },
    });
  }

  // ---- Medios -------------------------------------------------------------------------------------------------------

  async listMedia(query: CmsMediaQuery): Promise<CmsList<CmsMediaAsset>> {
    return listOf<CmsMediaAsset>(
      await this.client.read<unknown>('/admin/media', {
        query: {
          q: query.q?.trim() || undefined,
          folderId: query.folderId,
          type: query.type,
          sort: sortParam(query.sort, query.dir),
          page: query.page,
          perPage: query.perPage,
        },
      }),
      'biblioteca de medios',
    );
  }

  async getMedia(id: string): Promise<CmsMediaAsset | null> {
    const data = await this.client.readOrNull<unknown>(`/admin/media/${enc(id)}`);
    if (data === null) return null;
    return isRecord(data) ? (data as unknown as CmsMediaAsset) : outOfContract('medio', data);
  }

  async uploadMedia(
    files: readonly UploadedFile[],
    folderId?: string | null,
  ): Promise<Result<readonly CmsMediaAsset[]>> {
    const result = await this.client.request<{ items: CmsMediaAsset[] }>('POST', '/admin/media', {
      multipart: {
        fields: { folderId: folderId ?? undefined },
        // `files[0]`, `files[1]`…: Laravel los lee como el arreglo `files`.
        files: Object.fromEntries(files.map((file, i) => [`files[${i}]`, file])),
      },
    });
    if (!result.ok) return result;
    return { ok: true, value: arrayOf<CmsMediaAsset>(result.value?.items, 'medios subidos') };
  }

  updateMedia(id: string, input: UpdateCmsMediaInput): Promise<Result<CmsMediaAsset>> {
    return this.client.request('PATCH', `/admin/media/${enc(id)}`, { json: input });
  }

  deleteMedia(id: string): Promise<Result<null>> {
    return this.client.request('DELETE', `/admin/media/${enc(id)}`);
  }

  async mediaUsage(id: string): Promise<readonly CmsMediaUsage[]> {
    return arrayOf<CmsMediaUsage>(
      await this.client.read<unknown>(`/admin/media/${enc(id)}/usage`),
      'usos del medio',
    );
  }

  async listFolders(): Promise<readonly CmsMediaFolder[]> {
    return arrayOf<CmsMediaFolder>(
      unwrap(await this.client.request<unknown>('GET', '/admin/media/folders')),
      'carpetas',
    );
  }

  createFolder(name: string, parentId?: string | null): Promise<Result<CmsMediaFolder>> {
    return this.client.request('POST', '/admin/media/folders', {
      json: { name, ...(parentId ? { parentId } : {}) },
    });
  }

  renameFolder(id: string, name: string): Promise<Result<CmsMediaFolder>> {
    return this.client.request('PATCH', `/admin/media/folders/${enc(id)}`, { json: { name } });
  }

  deleteFolder(id: string): Promise<Result<null>> {
    return this.client.request('DELETE', `/admin/media/folders/${enc(id)}`);
  }
}
