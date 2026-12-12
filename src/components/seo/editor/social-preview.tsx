'use client';

import { useTranslations } from 'next-intl';
import { useState } from 'react';
import { cn } from '@/components/ui/cn';
import type { SharePreviewImage } from '@/web/seo/form';

const hostOf = (url: string): string => {
  try {
    return new URL(url).host;
  } catch {
    return url;
  }
};

/** Avisos sobre la imagen para compartir: medida recomendada 1200×630 y peso. */
export function imageWarnings(image: SharePreviewImage | null): Array<'small' | 'ratio' | 'heavy'> {
  if (!image) return [];
  const warnings: Array<'small' | 'ratio' | 'heavy'> = [];
  if (image.width && image.height) {
    if (image.width < 1200 || image.height < 630) warnings.push('small');
    const ratio = image.width / image.height;
    if (Math.abs(ratio - 1.91) > 0.25) warnings.push('ratio');
  }
  if (image.sizeBytes && image.sizeBytes > 300 * 1024) warnings.push('heavy');
  return warnings;
}

/**
 * Vistas previas al compartir: tarjeta de Facebook/WhatsApp/LinkedIn y tarjeta grande de X. Los textos se recortan con
 * CSS (cada red decide sus límites y cambian seguido).
 */
export function SocialPreview({
  title,
  description,
  url,
  image,
  twitterCard,
}: {
  title: string;
  description: string;
  url: string;
  image: SharePreviewImage | null;
  twitterCard: 'summary' | 'summary_large_image';
}) {
  const t = useTranslations('seo.preview');
  const [network, setNetwork] = useState<'facebook' | 'x'>('facebook');
  const host = hostOf(url);

  return (
    <figure className="space-y-3">
      <div className="flex items-center justify-between gap-3">
        <figcaption className="text-xs font-semibold tracking-[0.12em] text-stone uppercase">
          {t('social')}
        </figcaption>
        <div
          role="group"
          aria-label={t('network')}
          className="inline-flex rounded-lg border border-line bg-white p-0.5"
        >
          {(['facebook', 'x'] as const).map((option) => (
            <button
              key={option}
              type="button"
              aria-pressed={network === option}
              onClick={() => setNetwork(option)}
              className={cn(
                'h-7 rounded-md px-2.5 text-[0.6875rem] font-medium transition-colors',
                network === option ? 'bg-night text-cream' : 'text-stone hover:text-ink',
              )}
            >
              {t(option)}
            </button>
          ))}
        </div>
      </div>

      {network === 'facebook' ? (
        <div
          className="overflow-hidden rounded-xl border border-[#dadde1] bg-white shadow-xs"
          style={{ fontFamily: 'Helvetica, Arial, sans-serif' }}
        >
          <PreviewImage image={image} className="aspect-[1.91/1]" />
          <div className="border-t border-[#dadde1] bg-[#f0f2f5] px-3 py-2.5">
            <p className="truncate text-[12px] tracking-wide text-[#606770] uppercase">{host}</p>
            <p className="mt-0.5 line-clamp-2 text-[16px] leading-snug font-semibold text-[#1d2129]">
              {title || t('noTitle')}
            </p>
            <p className="mt-0.5 line-clamp-1 text-[14px] text-[#606770]">{description}</p>
          </div>
        </div>
      ) : twitterCard === 'summary' ? (
        <div
          className="flex overflow-hidden rounded-2xl border border-[#cfd9de] bg-white"
          style={{ fontFamily: 'Helvetica, Arial, sans-serif' }}
        >
          <PreviewImage
            image={image}
            className="aspect-square w-32 shrink-0 border-r border-[#cfd9de]"
          />
          <div className="min-w-0 p-3">
            <p className="truncate text-[13px] text-[#536471]">{host}</p>
            <p className="line-clamp-2 text-[15px] font-semibold text-[#0f1419]">
              {title || t('noTitle')}
            </p>
            <p className="line-clamp-2 text-[13px] text-[#536471]">{description}</p>
          </div>
        </div>
      ) : (
        <div style={{ fontFamily: 'Helvetica, Arial, sans-serif' }}>
          <div className="relative overflow-hidden rounded-2xl border border-[#cfd9de]">
            <PreviewImage image={image} className="aspect-[1.91/1]" />
            <span className="absolute bottom-3 left-3 max-w-[80%] truncate rounded bg-black/70 px-1.5 py-0.5 text-[13px] text-white">
              {title || t('noTitle')}
            </span>
          </div>
          <p className="mt-1 text-[13px] text-[#536471]">{t('fromHost', { host })}</p>
        </div>
      )}
    </figure>
  );
}

function PreviewImage({
  image,
  className,
}: {
  image: SharePreviewImage | null;
  className?: string;
}) {
  const t = useTranslations('seo.preview');
  if (!image) {
    return (
      <div className={cn('flex items-center justify-center bg-bone text-xs text-stone', className)}>
        {t('noImage')}
      </div>
    );
  }
  return (
    // Vista previa de un medio de la biblioteca o de la imagen de la marca: no pasa por next/image.
    // eslint-disable-next-line @next/next/no-img-element
    <img src={image.url} alt="" className={cn('w-full bg-bone object-cover', className)} />
  );
}
