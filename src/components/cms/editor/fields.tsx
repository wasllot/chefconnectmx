'use client';

import { FieldLabel, type CustomField } from '@puckeditor/core';
import { Images } from 'lucide-react';
import { useTranslations } from 'next-intl';
import Image from 'next/image';
import { useEffect, useId, useState } from 'react';
import { Button } from '@/components/ui/button';
import { cn } from '@/components/ui/cn';
import { Input, FieldHint, FieldError } from '@/components/ui/field';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { PHOTOS } from '@/components/site/photos';
import { BRAND_PHOTO_KEYS, isBrandPhotoKey, type CmsImage, type CmsLink } from '@/web/cms/blocks';
import { mediaRefOf } from '@/web/cms/media-ref';
import { isSafeHref, localeOfPath } from '@/web/cms/paths';
import { MediaPicker } from '../media/media-picker';
import { cachedAsset, loadAsset, thumbUrl } from '../media/media-store';
import { useEditorEnvironment } from './editor-context';
import { RichTextEditor } from './rich-text-editor';

/** Marca de los campos que guardan HTML (prueba de contrato contra `richText` de `shared/cms-blocks.json`). */
export const RICH_TEXT_MARK = 'cmsRichText';

/** Rutas del sitio que se sugieren en los campos de enlace (sin idioma). */
const SUGGESTED_PATHS = [
  '/allies',
  '/allies?type=chef',
  '/allies?type=mixologist',
  '/allies?type=sommelier',
  '/how-it-works',
  '/guarantee',
  '/verification',
  '/become-an-ally',
  '/ally/apply',
  '/faq',
  '/legal/terms',
  '/legal/privacy',
];

// ---- Enlace ---------------------------------------------------------------------------------------------------------

function LinkInput({
  label,
  value,
  onChange,
  readOnly,
}: {
  label: string;
  value: CmsLink | undefined;
  onChange: (value: CmsLink) => void;
  readOnly?: boolean;
}) {
  const t = useTranslations('cms.fields');
  const id = useId();
  const href = value?.href ?? '';
  const unsafe = href !== '' && !isSafeHref(href);
  const prefixed = href !== '' && localeOfPath(href) !== null;
  return (
    <FieldLabel label={label} el="div" readOnly={readOnly}>
      <div className="space-y-2">
        <Input
          aria-label={`${label}: ${t('linkLabel')}`}
          placeholder={t('linkLabel')}
          value={value?.label ?? ''}
          maxLength={200}
          readOnly={readOnly}
          onChange={(event) => onChange({ ...value, label: event.target.value })}
        />
        <Input
          aria-label={`${label}: ${t('linkHref')}`}
          placeholder="/allies"
          list={`${id}-paths`}
          value={href}
          maxLength={2000}
          readOnly={readOnly}
          aria-invalid={unsafe || undefined}
          onChange={(event) => onChange({ ...value, href: event.target.value.trim() })}
        />
        <datalist id={`${id}-paths`}>
          {SUGGESTED_PATHS.map((path) => (
            <option key={path} value={path} />
          ))}
        </datalist>
        {unsafe ? (
          <FieldError>{t('linkUnsafe')}</FieldError>
        ) : prefixed ? (
          <FieldHint className="text-warning">{t('linkHasLocale')}</FieldHint>
        ) : (
          <FieldHint>{t('linkHint')}</FieldHint>
        )}
      </div>
    </FieldLabel>
  );
}

export function linkField(label: string): CustomField<CmsLink | undefined> {
  return {
    type: 'custom',
    label,
    render: ({ value, onChange, readOnly }) => (
      <LinkInput label={label} value={value} onChange={onChange} readOnly={readOnly} />
    ),
  };
}

// ---- Imagen ---------------------------------------------------------------------------------------------------------

function ImageInput({
  label,
  value,
  onChange,
  readOnly,
}: {
  label: string;
  value: CmsImage | undefined;
  onChange: (value: CmsImage) => void;
  readOnly?: boolean;
}) {
  const t = useTranslations('cms.fields');
  const env = useEditorEnvironment();
  const [open, setOpen] = useState(false);
  const altId = useId();
  const photo = isBrandPhotoKey(value?.photo) ? value.photo : null;
  const mediaId = value?.mediaId ?? null;
  const [loaded, setLoaded] = useState(() => (mediaId ? cachedAsset(mediaId) : null));
  useEffect(() => {
    if (!mediaId) return;
    let alive = true;
    void loadAsset(mediaId).then((asset) => {
      if (alive) setLoaded(asset);
    });
    return () => {
      alive = false;
    };
  }, [mediaId]);
  const asset = mediaId && loaded?.id === mediaId ? loaded : null;
  const preview = asset ? thumbUrl(asset) : null;

  const chooseMedia = async (id: string | null) => {
    if (!id) {
      onChange(null);
      return;
    }
    const chosen = await loadAsset(id);
    if (chosen) env.registerMedia(mediaRefOf(chosen, env.locale));
    onChange({ mediaId: id, alt: value?.alt ?? '', photo: null });
  };

  return (
    <FieldLabel label={label} el="div" readOnly={readOnly}>
      <div className="space-y-2">
        {photo ? (
          <Image
            src={PHOTOS[photo].src}
            alt=""
            sizes="280px"
            className="aspect-[3/2] w-full rounded-lg border border-line object-cover"
          />
        ) : preview ? (
          // eslint-disable-next-line @next/next/no-img-element -- derivado WebP de la API
          <img
            src={preview}
            alt=""
            className="aspect-[3/2] w-full rounded-lg border border-line object-cover"
          />
        ) : (
          <p className="rounded-lg border border-dashed border-line px-3 py-4 text-xs text-stone">
            {t('noImage')}
          </p>
        )}
        {!readOnly && (
          <div className="flex flex-wrap items-center gap-1.5">
            <MediaPicker
              value={mediaId}
              onChange={(id) => void chooseMedia(id)}
              accept="image"
              label={t('library')}
            />
            <Popover open={open} onOpenChange={setOpen}>
              <PopoverTrigger asChild>
                <Button type="button" size="sm" variant="secondary">
                  <Images />
                  {t('brandPhotos')}
                </Button>
              </PopoverTrigger>
              <PopoverContent className="max-h-[min(70vh,34rem)] w-96 overflow-y-auto">
                <ul className="grid grid-cols-3 gap-2" aria-label={t('brandPhotos')}>
                  {BRAND_PHOTO_KEYS.map((key, index) => (
                    <li key={key}>
                      <button
                        type="button"
                        aria-pressed={photo === key}
                        aria-label={`${t('brandPhotos')} ${index + 1}`}
                        onClick={() => {
                          onChange({ mediaId: null, photo: key, alt: value?.alt ?? '' });
                          setOpen(false);
                        }}
                        className={cn(
                          'block w-full overflow-hidden rounded-md border-2 focus-visible:ring-2 focus-visible:ring-brand-700 focus-visible:outline-none',
                          photo === key ? 'border-brand-700' : 'border-transparent',
                        )}
                      >
                        <Image
                          src={PHOTOS[key].src}
                          alt=""
                          sizes="120px"
                          className="aspect-[3/2] w-full object-cover"
                        />
                      </button>
                    </li>
                  ))}
                </ul>
              </PopoverContent>
            </Popover>
            {photo && (
              <Button type="button" size="sm" variant="ghost" onClick={() => onChange(null)}>
                {t('removeImage')}
              </Button>
            )}
          </div>
        )}
        <div>
          <label htmlFor={altId} className="mb-1 block text-xs font-medium text-ink">
            {t('alt')}
          </label>
          <Input
            id={altId}
            value={value?.alt ?? ''}
            maxLength={300}
            readOnly={readOnly}
            onChange={(event) => onChange({ mediaId, photo, ...value, alt: event.target.value })}
          />
          <FieldHint>{t('altHint')}</FieldHint>
        </div>
      </div>
    </FieldLabel>
  );
}

export function imageField(label: string): CustomField<CmsImage | undefined> {
  return {
    type: 'custom',
    label,
    render: ({ value, onChange, readOnly }) => (
      <ImageInput label={label} value={value} onChange={onChange} readOnly={readOnly} />
    ),
  };
}

// ---- Texto enriquecido ----------------------------------------------------------------------------------------------

function RichTextInput({
  label,
  value,
  onChange,
  readOnly,
}: {
  label: string;
  value: string | undefined;
  onChange: (value: string) => void;
  readOnly?: boolean;
}) {
  const id = useId();
  return (
    <FieldLabel label={label} el="div" readOnly={readOnly}>
      <span id={`${id}-label`} className="sr-only">
        {label}
      </span>
      <RichTextEditor
        value={value ?? ''}
        onChange={onChange}
        readOnly={readOnly ?? false}
        labelledBy={`${id}-label`}
      />
    </FieldLabel>
  );
}

/** Campo de texto enriquecido (Tiptap). Solo para los campos declarados en `richText` del contrato. */
export function richTextField(label: string): CustomField<string | undefined> {
  return {
    type: 'custom',
    label,
    metadata: { [RICH_TEXT_MARK]: true },
    // El editor de Tiptap maneja su propio foco: Puck no debe tratarlo como texto en línea.
    contentEditable: false,
    render: ({ value, onChange, readOnly }) => (
      <RichTextInput label={label} value={value} onChange={onChange} readOnly={readOnly} />
    ),
  };
}
