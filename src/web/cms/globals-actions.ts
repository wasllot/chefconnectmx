'use server';

import { updateTag } from 'next/cache';
import { z } from 'zod';
import { CMS_GLOBAL_KEYS, CMS_TAGS, type CmsGlobalState } from '@/application/read-models/cms';
import { LOCALES } from '@/domain/shared/types';
import { cmsAccess } from './access';
import { failure, fromDomainError, success, type ActionResult } from './action-result';
import { GLOBAL_SCHEMAS } from './globals';

/**
 * Globales del sitio (encabezado, pie, aviso y contacto): guardar borrador y publicar, por idioma. Verifican sesión y rol y
 * validan la forma con el zod de `globals.ts` (la API solo exige URLs y textos seguros).
 */

const keySchema = z.enum(CMS_GLOBAL_KEYS);
const localeSchema = z.enum(LOCALES);

export async function saveGlobalAction(
  rawKey: unknown,
  rawLocale: unknown,
  content: unknown,
): Promise<ActionResult<CmsGlobalState>> {
  const access = await cmsAccess();
  if (!access.ok) return access.result;
  const key = keySchema.safeParse(rawKey);
  const locale = localeSchema.safeParse(rawLocale);
  if (!key.success || !locale.success) return failure('validation_failed');
  const parsed = GLOBAL_SCHEMAS[key.data].safeParse(content);
  if (!parsed.success) {
    return failure(
      'validation_failed',
      'invalid_content',
      {},
      parsed.error.issues.slice(0, 20).map((issue) => ({
        path: issue.path.join('.'),
        message: issue.message,
      })),
    );
  }
  const result = await access.cms.saveGlobal(key.data, locale.data, parsed.data);
  return result.ok ? success(result.value) : fromDomainError(result.error);
}

export async function publishGlobalAction(
  rawKey: unknown,
  rawLocale: unknown,
): Promise<ActionResult<null>> {
  const access = await cmsAccess();
  if (!access.ok) return access.result;
  const key = keySchema.safeParse(rawKey);
  const locale = localeSchema.safeParse(rawLocale);
  if (!key.success || !locale.success) return failure('validation_failed');
  const result = await access.cms.publishGlobal(key.data, locale.data);
  if (!result.ok) return fromDomainError(result.error);
  // Lectura de lo propio: el encabezado y el pie se ven ya cambiados (la API avisa igual por su cola).
  updateTag(CMS_TAGS.globalsOf(locale.data));
  updateTag(CMS_TAGS.globals);
  return success(null);
}
