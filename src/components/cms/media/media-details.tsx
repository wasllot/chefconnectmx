'use client';

import { Copy, ExternalLink, Trash2 } from 'lucide-react';
import { useLocale, useTranslations } from 'next-intl';
import { useEffect, useState, type MouseEvent } from 'react';
import { toast } from 'sonner';
import type { CmsMediaAsset, CmsMediaFolder, CmsMediaUsage } from '@/application/read-models/cms';
import { Button } from '@/components/ui/button';
import { Input, Label, NativeSelect, Textarea, FieldHint } from '@/components/ui/field';
import type { LocalizedText } from '@/domain/shared/types';
import { deleteMediaAction, mediaUsageAction, updateMediaAction } from '@/web/cms/media-actions';
import { Sheet } from '../editor/sheet';
import { useActionMessage } from '../use-action-message';
import { forgetAsset, formatBytes, originalUrl, thumbUrl } from './media-store';

type Texts = { alt: LocalizedText; title: LocalizedText; caption: LocalizedText };

/**
 * Detalles de un medio: texto alternativo, título y pie en español e inglés, carpeta, punto focal (clic sobre la foto), usos
 * en el sitio y borrado. Si el archivo se usa, la API bloquea el borrado (`media_in_use`) y aquí se listan los usos.
 */
export function MediaDetails({
  asset,
  base,
  folders,
  onClose,
  onSaved,
  onDeleted,
}: {
  asset: CmsMediaAsset;
  base: string | null;
  folders: readonly CmsMediaFolder[];
  onClose: () => void;
  onSaved: (asset: CmsMediaAsset) => void;
  onDeleted: (id: string) => void;
}) {
  const t = useTranslations('cms.media.details');
  const media = useTranslations('cms.media');
  const locale = useLocale();
  const message = useActionMessage();
  const [texts, setTexts] = useState<Texts>({
    alt: asset.alt,
    title: asset.title,
    caption: asset.caption,
  });
  const [folderId, setFolderId] = useState(asset.folderId ?? '');
  const [focal, setFocal] = useState({ x: asset.focalX ?? 50, y: asset.focalY ?? 50 });
  const [usages, setUsages] = useState<readonly CmsMediaUsage[] | null>(null);
  const [blocked, setBlocked] = useState<readonly CmsMediaUsage[] | null>(null);
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    let alive = true;
    void mediaUsageAction(asset.id).then((result) => {
      if (alive && result.ok) setUsages(result.value);
    });
    return () => {
      alive = false;
    };
  }, [asset.id]);

  const url = thumbUrl(asset, base);
  const original = originalUrl(asset, base);

  const setText = (field: keyof Texts, lang: 'es' | 'en', value: string) =>
    setTexts((current) => ({ ...current, [field]: { ...current[field], [lang]: value } }));

  const pickFocal = (event: MouseEvent<HTMLButtonElement>) => {
    const rect = event.currentTarget.getBoundingClientRect();
    setFocal({
      x: Math.round(((event.clientX - rect.left) / rect.width) * 100),
      y: Math.round(((event.clientY - rect.top) / rect.height) * 100),
    });
  };

  const save = async () => {
    setBusy(true);
    const result = await updateMediaAction(asset.id, {
      ...texts,
      folderId: folderId || null,
      ...(asset.kind === 'image' ? { focalX: focal.x, focalY: focal.y } : {}),
    });
    setBusy(false);
    if (!result.ok) {
      toast.error(message(result));
      return;
    }
    toast.success(t('saved'));
    onSaved(result.value);
  };

  const remove = async () => {
    if (!window.confirm(t('deleteConfirm', { name: asset.originalName }))) return;
    setBusy(true);
    const result = await deleteMediaAction(asset.id);
    setBusy(false);
    if (!result.ok) {
      const inUse = result.reason === 'media_in_use';
      if (inUse && Array.isArray(result.details['usages'])) {
        setBlocked(result.details['usages'] as CmsMediaUsage[]);
      }
      toast.error(message(result));
      return;
    }
    forgetAsset(asset.id);
    toast.success(t('deleted'));
    onDeleted(asset.id);
  };

  const copy = async () => {
    if (!original) return;
    await navigator.clipboard.writeText(original);
    toast.success(t('copied'));
  };

  return (
    <Sheet
      open
      onOpenChange={(open) => !open && onClose()}
      title={t('title')}
      description={`${asset.originalName} · ${formatBytes(asset.sizeBytes, locale)}${
        asset.width && asset.height ? ` · ${asset.width} × ${asset.height}` : ''
      }`}
      closeLabel={media('picker.cancel')}
    >
      <div className="space-y-5">
        {asset.kind === 'image' && url && (
          <div>
            <p className="mb-1.5 text-sm font-medium text-ink">{t('focal')}</p>
            <button
              type="button"
              onClick={pickFocal}
              className="relative block w-full cursor-crosshair overflow-hidden rounded-lg focus-visible:ring-2 focus-visible:ring-brand-700 focus-visible:outline-none"
              aria-label={`${t('focal')}: ${focal.x} %, ${focal.y} %`}
            >
              {/* eslint-disable-next-line @next/next/no-img-element -- derivado WebP de la API */}
              <img src={url} alt="" className="block w-full" />
              <span
                aria-hidden="true"
                className="absolute size-5 -translate-x-1/2 -translate-y-1/2 rounded-full border-2 border-white bg-brand-500/80 shadow-[0_0_0_2px_rgb(10_10_10/0.6)]"
                style={{ left: `${focal.x}%`, top: `${focal.y}%` }}
              />
            </button>
            <FieldHint>{t('focalHint')}</FieldHint>
          </div>
        )}

        {(['alt', 'title', 'caption'] as const).map((field) => (
          <fieldset key={field} className="space-y-2">
            <legend className="text-sm font-medium text-ink">
              {field === 'alt' ? t('alt') : field === 'title' ? t('titleLabel') : t('caption')}
            </legend>
            {(['es', 'en'] as const).map((lang) => {
              const id = `media-${field}-${lang}`;
              const max = field === 'alt' ? 300 : field === 'title' ? 200 : 1000;
              return (
                <div key={lang}>
                  <Label htmlFor={id} className="text-xs text-stone">
                    {t(lang)}
                  </Label>
                  {field === 'caption' ? (
                    <Textarea
                      id={id}
                      maxLength={max}
                      value={texts[field][lang]}
                      onChange={(event) => setText(field, lang, event.target.value)}
                    />
                  ) : (
                    <Input
                      id={id}
                      maxLength={max}
                      value={texts[field][lang]}
                      onChange={(event) => setText(field, lang, event.target.value)}
                    />
                  )}
                </div>
              );
            })}
            {field === 'alt' && <FieldHint>{t('altHint')}</FieldHint>}
          </fieldset>
        ))}

        <div>
          <Label htmlFor="media-folder">{t('folder')}</Label>
          <NativeSelect
            id="media-folder"
            value={folderId}
            onChange={(event) => setFolderId(event.target.value)}
          >
            <option value="">{media('folders.root')}</option>
            {folders.map((folder) => (
              <option key={folder.id} value={folder.id}>
                {folder.name}
              </option>
            ))}
          </NativeSelect>
        </div>

        <div className="flex flex-wrap gap-2">
          <Button type="button" variant="primary" onClick={() => void save()} disabled={busy}>
            {t('save')}
          </Button>
          {original && (
            <>
              <Button asChild variant="secondary">
                <a href={original} target="_blank" rel="noopener noreferrer">
                  <ExternalLink />
                  {t('open')}
                </a>
              </Button>
              <Button type="button" variant="ghost" onClick={() => void copy()}>
                <Copy />
                {t('copy')}
              </Button>
            </>
          )}
        </div>

        <section aria-labelledby="media-usages" className="border-t border-line pt-4">
          <h3 id="media-usages" className="text-sm font-semibold text-ink">
            {t('usages')}
          </h3>
          {usages === null ? null : usages.length === 0 ? (
            <p className="mt-1 text-sm text-stone">{t('noUsages')}</p>
          ) : (
            <UsageList usages={usages} />
          )}
        </section>

        {blocked && (
          <div role="alert" className="rounded-lg border border-danger/25 bg-danger/5 p-3 text-sm">
            <p className="font-semibold text-danger">{t('inUse')}</p>
            <UsageList usages={blocked} />
          </div>
        )}

        <Button type="button" variant="danger" onClick={() => void remove()} disabled={busy}>
          <Trash2 />
          {t('delete')}
        </Button>
      </div>
    </Sheet>
  );
}

function UsageList({ usages }: { usages: readonly CmsMediaUsage[] }) {
  return (
    <ul className="mt-2 space-y-1 text-sm text-ink">
      {usages.map((usage) => (
        <li key={`${usage.entityType}-${usage.entityId}`} className="flex gap-2">
          <span className="rounded bg-cream px-1.5 text-xs text-stone">{usage.entityType}</span>
          {usage.entityType === 'page' ? (
            <a className="underline-offset-2 hover:underline" href={`./cms/${usage.entityId}`}>
              {usage.label}
            </a>
          ) : (
            <span>{usage.label}</span>
          )}
        </li>
      ))}
    </ul>
  );
}
