'use client';

import { Monitor, Smartphone } from 'lucide-react';
import { useTranslations } from 'next-intl';
import { useState } from 'react';
import { cn } from '@/components/ui/cn';
import { TITLE_MAX_WIDTH_PX, truncateToLength, truncateToWidth } from '@/domain/seo/pixel-width';

/** Recortes aproximados de Google (no publicados): título por ancho en píxeles y descripción por caracteres. */
const DESKTOP = { titleWidth: TITLE_MAX_WIDTH_PX, titleFont: 20, description: 156 };
const MOBILE = { titleWidth: 2 * 300, titleFont: 18, description: 120 };

function breadcrumbUrl(url: string): {
  readonly origin: string;
  readonly trail: readonly string[];
} {
  try {
    const parsed = new URL(url);
    return { origin: parsed.origin, trail: parsed.pathname.split('/').filter(Boolean) };
  } catch {
    return { origin: url, trail: [] };
  }
}

/**
 * Vista previa del resultado de Google (escritorio y móvil): nombre del sitio, URL como migas, título recortado por
 * ancho en píxeles y descripción recortada. Es aproximada: Google puede reescribir títulos y descripciones.
 */
export function SerpPreview({
  title,
  description,
  url,
  siteName,
}: {
  title: string;
  description: string;
  url: string;
  siteName: string;
}) {
  const t = useTranslations('seo.preview');
  const [device, setDevice] = useState<'desktop' | 'mobile'>('desktop');
  const spec = device === 'desktop' ? DESKTOP : MOBILE;
  const shownTitle = truncateToWidth(title || t('noTitle'), spec.titleWidth, spec.titleFont);
  const shownDescription = truncateToLength(description || t('noDescription'), spec.description);
  const { origin, trail } = breadcrumbUrl(url);

  return (
    <figure className="space-y-3">
      <div className="flex items-center justify-between gap-3">
        <figcaption className="text-xs font-semibold tracking-[0.12em] text-stone uppercase">
          {t('google')}
        </figcaption>
        <div
          role="group"
          aria-label={t('device')}
          className="inline-flex rounded-lg border border-line bg-white p-0.5"
        >
          {(['desktop', 'mobile'] as const).map((option) => (
            <button
              key={option}
              type="button"
              aria-pressed={device === option}
              onClick={() => setDevice(option)}
              className={cn(
                'inline-flex h-7 items-center gap-1.5 rounded-md px-2 text-[0.6875rem] font-medium transition-colors',
                device === option ? 'bg-night text-cream' : 'text-stone hover:text-ink',
              )}
            >
              {option === 'desktop' ? (
                <Monitor className="size-3.5" aria-hidden="true" />
              ) : (
                <Smartphone className="size-3.5" aria-hidden="true" />
              )}
              {t(option)}
            </button>
          ))}
        </div>
      </div>

      <div
        className={cn(
          'rounded-xl border border-line bg-white p-4 shadow-xs',
          device === 'mobile' && 'mx-auto max-w-[360px]',
        )}
        style={{ fontFamily: 'Arial, Helvetica, sans-serif' }}
      >
        <div className="flex items-center gap-2.5">
          <span
            aria-hidden="true"
            className="flex size-7 shrink-0 items-center justify-center rounded-full border border-[#dadce0] bg-[#f1f3f4] text-[0.625rem] font-bold text-night"
          >
            {siteName.slice(0, 1).toUpperCase()}
          </span>
          <div className="min-w-0 leading-tight">
            <p className="truncate text-[14px] text-[#202124]">{siteName}</p>
            <p className="truncate text-[12px] text-[#4d5156]">{[origin, ...trail].join(' › ')}</p>
          </div>
        </div>
        <p
          className={cn(
            'mt-2 leading-snug text-[#1a0dab]',
            device === 'desktop' ? 'text-[20px]' : 'text-[18px]',
          )}
        >
          {shownTitle.text}
        </p>
        <p className="mt-1 text-[14px] leading-[1.58] text-[#4d5156]">{shownDescription.text}</p>
      </div>
      {(shownTitle.truncated || shownDescription.truncated) && (
        <p className="text-xs text-warning">{t('truncated')}</p>
      )}
      <p className="text-[0.6875rem] leading-relaxed text-stone">{t('disclaimer')}</p>
    </figure>
  );
}
