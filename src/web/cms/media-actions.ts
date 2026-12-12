'use server';

import { z } from 'zod';
import type {
  CmsList,
  CmsMediaAsset,
  CmsMediaFolder,
  CmsMediaUsage,
} from '@/application/read-models/cms';
import type { UploadedFile } from '@/application/uploads';
import { getContainer } from '@/infrastructure/container';
import { cmsAccess } from './access';
import { failure, fromDomainError, success, type ActionResult } from './action-result';
import { MAX_UPLOAD_BYTES, MAX_UPLOAD_FILES, MEDIA_ACCEPT } from './media-constants';

/**
 * Server Actions de la biblioteca de medios (la usan la pantalla de Medios y el selector del builder). Cada una verifica la
 * sesión y el rol (`editor`/`admin`) y valida su entrada; la API valida el archivo por su firma real.
 */

const id = z.string().min(1).max(64);

const querySchema = z.object({
  q: z.string().max(100).optional(),
  folderId: z.string().max(64).optional(),
  type: z.enum(['image', 'pdf']).optional(),
  sort: z.enum(['createdAt', 'name', 'size']).optional(),
  dir: z.enum(['asc', 'desc']).optional(),
  page: z.number().int().min(1).max(10_000).optional(),
  perPage: z.number().int().min(1).max(100).optional(),
});

/** Listado de la biblioteca con la base de las URL públicas (el navegador arma las miniaturas con ella). */
export async function listMediaAction(
  query: z.input<typeof querySchema>,
): Promise<ActionResult<CmsList<CmsMediaAsset> & { readonly mediaBaseUrl: string }>> {
  const access = await cmsAccess();
  if (!access.ok) return access.result;
  const parsed = querySchema.safeParse(query);
  if (!parsed.success) return failure('validation_failed');
  const [list, { mediaBaseUrl }] = await Promise.all([
    access.cms.listMedia(parsed.data),
    getContainer(),
  ]);
  return success({ ...list, mediaBaseUrl });
}

export async function getMediaAction(mediaId: string): Promise<ActionResult<CmsMediaAsset>> {
  const access = await cmsAccess();
  if (!access.ok) return access.result;
  const parsed = id.safeParse(mediaId);
  if (!parsed.success) return failure('validation_failed');
  const asset = await access.cms.getMedia(parsed.data);
  return asset ? success(asset) : failure('not_found');
}

/**
 * Sube archivos (`files`, 1–20) a una carpeta. El navegador sube de uno en uno para dar progreso y errores por archivo;
 * la API rechaza SVG, archivos dañados y los de más de 10 MB (`upload_invalid`, con `details.name`).
 */
export async function uploadMediaAction(
  formData: FormData,
): Promise<ActionResult<readonly CmsMediaAsset[]>> {
  const access = await cmsAccess();
  if (!access.ok) return access.result;
  const files = formData.getAll('files').filter((value): value is File => value instanceof File);
  const folderRaw = formData.get('folderId');
  const folderId = typeof folderRaw === 'string' && folderRaw ? folderRaw.slice(0, 64) : null;
  if (files.length === 0 || files.length > MAX_UPLOAD_FILES) {
    return failure('upload_invalid', 'count');
  }
  for (const file of files) {
    if (file.size === 0) return failure('upload_invalid', 'empty', { name: file.name });
    if (file.size > MAX_UPLOAD_BYTES)
      return failure('upload_invalid', 'too_big', { name: file.name });
    if (!(MEDIA_ACCEPT as readonly string[]).includes(file.type)) {
      return failure('upload_invalid', 'type', { name: file.name });
    }
  }
  const uploads: UploadedFile[] = await Promise.all(
    files.map(async (file) => ({
      fileName: file.name.slice(0, 200),
      contentType: file.type,
      data: new Uint8Array(await file.arrayBuffer()),
    })),
  );
  const result = await access.cms.uploadMedia(uploads, folderId);
  return result.ok ? success(result.value) : fromDomainError(result.error);
}

const localized = (max: number) =>
  z.object({ es: z.string().trim().max(max), en: z.string().trim().max(max) });

const patchSchema = z.object({
  alt: localized(300).optional(),
  title: localized(200).optional(),
  caption: localized(1000).optional(),
  folderId: z.string().max(64).nullable().optional(),
  focalX: z.number().min(0).max(100).optional(),
  focalY: z.number().min(0).max(100).optional(),
});

export async function updateMediaAction(
  mediaId: string,
  patch: z.input<typeof patchSchema>,
): Promise<ActionResult<CmsMediaAsset>> {
  const access = await cmsAccess();
  if (!access.ok) return access.result;
  const parsedId = id.safeParse(mediaId);
  const parsed = patchSchema.safeParse(patch);
  if (!parsedId.success || !parsed.success) return failure('validation_failed');
  const data = parsed.data;
  const result = await access.cms.updateMedia(parsedId.data, {
    ...data,
    ...(data.focalX !== undefined ? { focalX: Math.round(data.focalX) } : {}),
    ...(data.focalY !== undefined ? { focalY: Math.round(data.focalY) } : {}),
  });
  return result.ok ? success(result.value) : fromDomainError(result.error);
}

/** Borrado lógico. En uso → `invalid_transition` con `reason = media_in_use` y la lista de usos. */
export async function deleteMediaAction(mediaId: string): Promise<ActionResult<null>> {
  const access = await cmsAccess();
  if (!access.ok) return access.result;
  const parsed = id.safeParse(mediaId);
  if (!parsed.success) return failure('validation_failed');
  const result = await access.cms.deleteMedia(parsed.data);
  return result.ok ? success(null) : fromDomainError(result.error);
}

export async function mediaUsageAction(
  mediaId: string,
): Promise<ActionResult<readonly CmsMediaUsage[]>> {
  const access = await cmsAccess();
  if (!access.ok) return access.result;
  const parsed = id.safeParse(mediaId);
  if (!parsed.success) return failure('validation_failed');
  return success(await access.cms.mediaUsage(parsed.data));
}

export async function listFoldersAction(): Promise<ActionResult<readonly CmsMediaFolder[]>> {
  const access = await cmsAccess();
  if (!access.ok) return access.result;
  return success(await access.cms.listFolders());
}

const folderName = z.string().trim().min(1).max(80);

export async function createFolderAction(
  name: string,
  parentId: string | null = null,
): Promise<ActionResult<CmsMediaFolder>> {
  const access = await cmsAccess();
  if (!access.ok) return access.result;
  const parsed = folderName.safeParse(name);
  if (!parsed.success) return failure('validation_failed', 'invalid_folder_name');
  const parent = parentId === null ? null : id.safeParse(parentId);
  if (parent && !parent.success) return failure('validation_failed');
  const result = await access.cms.createFolder(parsed.data, parent?.data ?? null);
  return result.ok ? success(result.value) : fromDomainError(result.error);
}

export async function renameFolderAction(
  folderId: string,
  name: string,
): Promise<ActionResult<CmsMediaFolder>> {
  const access = await cmsAccess();
  if (!access.ok) return access.result;
  const parsedId = id.safeParse(folderId);
  const parsed = folderName.safeParse(name);
  if (!parsedId.success || !parsed.success) {
    return failure('validation_failed', 'invalid_folder_name');
  }
  const result = await access.cms.renameFolder(parsedId.data, parsed.data);
  return result.ok ? success(result.value) : fromDomainError(result.error);
}

export async function deleteFolderAction(folderId: string): Promise<ActionResult<null>> {
  const access = await cmsAccess();
  if (!access.ok) return access.result;
  const parsed = id.safeParse(folderId);
  if (!parsed.success) return failure('validation_failed');
  const result = await access.cms.deleteFolder(parsed.data);
  return result.ok ? success(null) : fromDomainError(result.error);
}
