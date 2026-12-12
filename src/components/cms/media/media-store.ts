'use client';

import type { CmsMediaAsset } from '@/application/read-models/cms';
import { getMediaAction } from '@/web/cms/media-actions';

/**
 * Memoria del navegador de los medios ya vistos (listados, subidas, selección) y de la base de sus URL públicas. Evita
 * volver a pedir a la API un medio que ya se mostró (miniatura del selector, lienzo del editor).
 */
const assets = new Map<string, CmsMediaAsset>();
let base: string | null = null;

export function rememberAssets(list: readonly CmsMediaAsset[]): void {
  for (const asset of list) assets.set(asset.id, asset);
}

export const forgetAsset = (id: string): void => {
  assets.delete(id);
};

export function rememberBase(url: string | null): void {
  if (url) base = url.replace(/\/+$/, '');
}

export const mediaBase = (): string | null => base;

export const cachedAsset = (id: string): CmsMediaAsset | null => assets.get(id) ?? null;

/** El medio desde la memoria o, si no está, desde la API. `null` si ya no existe o no se puede leer. */
export async function loadAsset(id: string): Promise<CmsMediaAsset | null> {
  const cached = assets.get(id);
  if (cached) return cached;
  const result = await getMediaAction(id);
  if (!result.ok) return null;
  assets.set(id, result.value);
  return result.value;
}

/** URL de la miniatura: el derivado más chico (≥ 320 px si hay) o el original. */
export function thumbUrl(asset: CmsMediaAsset, baseUrl: string | null = base): string | null {
  if (!baseUrl || asset.kind !== 'image') return null;
  const variants = [...asset.variants].sort((a, b) => a.width - b.width);
  const path = variants.find((v) => v.width >= 320)?.path ?? variants[0]?.path ?? asset.path;
  return `${baseUrl}/${path}`;
}

export const originalUrl = (asset: CmsMediaAsset, baseUrl: string | null = base): string | null =>
  baseUrl ? `${baseUrl}/${asset.path}` : null;

/** Tamaño legible (KB/MB). */
export function formatBytes(bytes: number, locale: string): string {
  const units = ['B', 'KB', 'MB', 'GB'];
  let value = bytes;
  let unit = 0;
  while (value >= 1024 && unit < units.length - 1) {
    value /= 1024;
    unit += 1;
  }
  return `${new Intl.NumberFormat(locale, { maximumFractionDigits: unit === 0 ? 0 : 1 }).format(value)} ${units[unit]}`;
}
