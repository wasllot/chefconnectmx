import type { UploadedFile } from '@/application/uploads';
import type { Result } from '@/domain/shared/result';
import type { Locale, LocalizedText } from '@/domain/shared/types';
import type {
  CmsContent,
  CmsGlobalKey,
  CmsGlobalState,
  CmsList,
  CmsMediaAsset,
  CmsMediaFolder,
  CmsMediaQuery,
  CmsMediaUsage,
  CmsPageDetail,
  CmsPageQuery,
  CmsPageRow,
  CmsPageVersion,
  CmsPreviewToken,
  CmsPublicGlobals,
  CmsPublishResult,
  CmsResolution,
  CmsResolvedPage,
  CmsSaveDraftResult,
  CmsTemplate,
  CmsVersionKind,
  CmsVersionSummary,
} from '@/application/read-models/cms';

export interface CreateCmsPageInput {
  readonly locale: Locale;
  /** Ruta sin prefijo de idioma. */
  readonly path: string;
  readonly title: string;
  readonly template?: CmsTemplate;
  /** Para crearla como traducción de otra página. */
  readonly translationGroupId?: string;
}

export interface UpdateCmsPageInput {
  readonly path?: string;
  readonly title?: string;
  readonly template?: CmsTemplate;
}

export interface SaveCmsDraftInput {
  readonly content: CmsContent;
  /** Versión sobre la que se editó (0 si la página no tenía): si hay una más nueva → `concurrency_conflict`. */
  readonly baseVersionNo: number;
  readonly autosave: boolean;
  readonly note?: string;
}

export interface PublishCmsPageInput {
  readonly versionNo?: number;
  /** ISO‑8601. Vacío o pasado = ya; futuro = programa. */
  readonly publishAt?: string | null;
  readonly unpublishAt?: string | null;
}

export interface UpdateCmsMediaInput {
  readonly alt?: LocalizedText;
  readonly title?: LocalizedText;
  readonly caption?: LocalizedText;
  readonly folderId?: string | null;
  readonly focalX?: number;
  readonly focalY?: number;
}

/**
 * Puerto del CMS (páginas del builder, versiones, globales y medios), contra la API de Laravel (docs/API-CMS.md). La API
 * decide y valida todo (rol `editor`/`admin`, rutas, contenido); aquí solo viajan los datos.
 *
 * - Lecturas públicas: nunca envían credenciales y pueden ir a la caché de datos de Next con las etiquetas de §6.
 * - Operaciones del panel: devuelven `Result` con el `DomainError` de la API (el motivo fino va en `details.reason`).
 * - Fallos técnicos (red, 5xx): se lanzan, como en el resto de adaptadores.
 */
export interface CmsGateway {
  // ---- Público ----
  /** Página publicada de una ruta, su redirección o nada. */
  resolvePage(locale: Locale, path: string): Promise<CmsResolution>;
  /** Versión de trabajo (o la del token) de la vista previa; `null` si el token no sirve o venció. */
  previewPage(token: string): Promise<CmsResolvedPage | null>;
  /** Globales publicados de un idioma. */
  publicGlobals(locale: Locale): Promise<CmsPublicGlobals>;

  // ---- Páginas (panel) ----
  listPages(query: CmsPageQuery): Promise<CmsList<CmsPageRow>>;
  getPage(id: string): Promise<CmsPageDetail | null>;
  createPage(input: CreateCmsPageInput): Promise<Result<{ readonly pageId: string }>>;
  updatePage(
    id: string,
    input: UpdateCmsPageInput,
  ): Promise<Result<{ readonly redirectCreated: boolean }>>;
  /** Archiva (sale del público, libera la ruta y conserva el historial). */
  archivePage(id: string): Promise<Result<null>>;
  /** Crea la traducción copiando el contenido (la API intenta traducir la prosa). */
  translatePage(id: string, targetLocale: Locale): Promise<Result<{ readonly pageId: string }>>;
  listVersions(
    id: string,
    options?: { readonly kind?: CmsVersionKind; readonly limit?: number },
  ): Promise<readonly CmsVersionSummary[]>;
  getVersion(id: string, versionNo: number): Promise<CmsPageVersion | null>;
  saveDraft(id: string, input: SaveCmsDraftInput): Promise<Result<CmsSaveDraftResult>>;
  publish(id: string, input: PublishCmsPageInput): Promise<Result<CmsPublishResult>>;
  unpublish(id: string): Promise<Result<null>>;
  /** Nueva versión de trabajo copiada de la indicada (lo publicado no cambia). */
  restore(id: string, versionNo: number): Promise<Result<{ readonly versionNo: number }>>;
  previewToken(
    id: string,
    options?: { readonly ttlMinutes?: number; readonly versionNo?: number },
  ): Promise<Result<CmsPreviewToken>>;

  // ---- Globales (panel) ----
  getGlobal(key: CmsGlobalKey, locale: Locale): Promise<CmsGlobalState | null>;
  saveGlobal(key: CmsGlobalKey, locale: Locale, content: unknown): Promise<Result<CmsGlobalState>>;
  publishGlobal(key: CmsGlobalKey, locale: Locale): Promise<Result<null>>;

  // ---- Medios (panel) ----
  listMedia(query: CmsMediaQuery): Promise<CmsList<CmsMediaAsset>>;
  getMedia(id: string): Promise<CmsMediaAsset | null>;
  uploadMedia(
    files: readonly UploadedFile[],
    folderId?: string | null,
  ): Promise<Result<readonly CmsMediaAsset[]>>;
  updateMedia(id: string, input: UpdateCmsMediaInput): Promise<Result<CmsMediaAsset>>;
  /** Borrado lógico. En uso → `invalid_transition` con `details.reason = media_in_use` y `details.usages`. */
  deleteMedia(id: string): Promise<Result<null>>;
  mediaUsage(id: string): Promise<readonly CmsMediaUsage[]>;
  listFolders(): Promise<readonly CmsMediaFolder[]>;
  createFolder(name: string, parentId?: string | null): Promise<Result<CmsMediaFolder>>;
  renameFolder(id: string, name: string): Promise<Result<CmsMediaFolder>>;
  deleteFolder(id: string): Promise<Result<null>>;
}
