'use client';

import { ImagePlus, X } from 'lucide-react';
import { useTranslations } from 'next-intl';
import { useEffect, useState } from 'react';
import type { CmsMediaAsset } from '@/application/read-models/cms';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogFooter, DialogHeader } from '@/components/ui/dialog';
import { MediaBrowser } from './media-browser';
import { cachedAsset, loadAsset, thumbUrl } from './media-store';

export interface MediaPickerProps {
  /** Id del medio elegido (`media_assets.id`), o `null`. */
  readonly value: string | null;
  readonly onChange: (mediaId: string | null) => void;
  /** Solo imágenes (por omisión) o también PDF. */
  readonly accept?: 'image' | 'any';
  /** Texto del botón / etiqueta accesible. */
  readonly label: string;
}

/**
 * Selector de la biblioteca de medios (diálogo con búsqueda, carpetas y subida). Lo usan los campos de imagen del builder
 * y el panel SEO (imagen para compartir). El builder (F2) lo implementa; el módulo SEO (F3) lo consume.
 *
 * Contrato entre los dos: las props no cambian sin acordarlo.
 */
export function MediaPicker({ value, onChange, accept = 'image', label }: MediaPickerProps) {
  const t = useTranslations('cms.media.picker');
  const fields = useTranslations('cms.fields');
  const [open, setOpen] = useState(false);
  const [loaded, setLoaded] = useState<CmsMediaAsset | null>(() =>
    value ? cachedAsset(value) : null,
  );
  const [selected, setSelected] = useState<CmsMediaAsset | null>(null);

  // La miniatura del medio elegido (de la memoria o de la API).
  useEffect(() => {
    if (!value) return;
    let alive = true;
    void loadAsset(value).then((asset) => {
      if (alive) setLoaded(asset);
    });
    return () => {
      alive = false;
    };
  }, [value]);
  const current = value && loaded?.id === value ? loaded : null;

  const thumb = current ? thumbUrl(current) : null;

  return (
    <div className="flex items-center gap-3">
      {value && (
        <span className="block size-14 shrink-0 overflow-hidden rounded-lg border border-line bg-cream">
          {thumb && (
            // eslint-disable-next-line @next/next/no-img-element -- derivado WebP de la API
            <img src={thumb} alt="" className="size-full object-cover" />
          )}
        </span>
      )}
      <div className="flex flex-wrap gap-1.5">
        <Button type="button" size="sm" variant="secondary" onClick={() => setOpen(true)}>
          <ImagePlus />
          {value ? fields('changeImage') : label}
        </Button>
        {value && (
          <Button
            type="button"
            size="sm"
            variant="ghost"
            onClick={() => onChange(null)}
            aria-label={`${fields('removeImage')}: ${label}`}
          >
            <X />
            {fields('removeImage')}
          </Button>
        )}
      </div>

      <Dialog
        open={open}
        onOpenChange={(next) => {
          setOpen(next);
          if (!next) setSelected(null);
        }}
      >
        <DialogContent closeLabel={t('cancel')} className="max-w-5xl">
          <DialogHeader title={label || t('title')} description={t('description')} />
          {open && (
            <MediaBrowser
              mode="picker"
              accept={accept}
              selectedId={selected?.id ?? value}
              onSelect={setSelected}
            />
          )}
          <DialogFooter>
            <Button type="button" variant="ghost" onClick={() => setOpen(false)}>
              {t('cancel')}
            </Button>
            <Button
              type="button"
              variant="primary"
              disabled={!selected}
              onClick={() => {
                if (!selected) return;
                setLoaded(selected);
                onChange(selected.id);
                setOpen(false);
                setSelected(null);
              }}
            >
              {t('select')}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  );
}
