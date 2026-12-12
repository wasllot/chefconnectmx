import { clsx } from 'clsx';
import { useTranslations } from 'next-intl';
import { ViewTransition } from 'react';
import type { AllyType } from '@/domain/ally/ally-type';
import { Link } from '@/i18n/navigation';
import { BrandFrame, initialsOf } from './brand-frame';
import { Photo, type ImageRef } from './photo';
import { Reveal, type RevealVariant } from './reveal';
import { Arrow } from './smart-link';

/**
 * Datos planos de una tarjeta de aliado (serializables: sirven en el servidor, en el navegador y en el builder).
 * Se arman en la página con `toAllyCard()` (src/web/ally-cards.ts) a partir del catálogo.
 */
export interface AllyCardData {
  readonly id: string;
  readonly slug: string;
  readonly type: AllyType;
  /** Ruta del perfil sin idioma, p. ej. `/mixologo/diego-salazar`. */
  readonly href: string;
  readonly name: string;
  readonly headline: string;
  readonly zones: readonly string[];
  /** Precio por persona más bajo, ya formateado ("$1,450"). */
  readonly priceFrom: string | null;
  /**
   * Total estimado para los invitados que pidió el filtro (P-01), ya formateado; `fromTotal` = hay paquetes con distinto
   * total (se lee «desde»). Sin filtro de invitados no hay estimado y la tarjeta muestra el precio por persona.
   */
  readonly estimate?: {
    readonly guests: number;
    readonly total: string;
    readonly fromTotal: boolean;
  } | null;
  readonly rating: { readonly average: number; readonly count: number } | null;
  /** Retrato (4:5). Sin foto: marco de marca con iniciales. */
  readonly image: ImageRef | null;
  /** Segunda foto que aparece al pasar el cursor o con foco (galería). */
  readonly secondaryImage: ImageRef | null;
}

/** Nombre de la transición compartida tarjeta → héroe del perfil. */
export const allyPhotoTransitionName = (slug: string) => `ally-photo-${slug}`;

/**
 * Tarjeta de aliado (02 §6.6): imagen 4:5 de esquinas rectas con segunda foto al pasar el cursor, etiqueta
 * `TIPO · ZONA`, nombre grande, precio por persona en cifras tabulares, valoración y "Verificado". Sin caja ni
 * sombra: filete inferior y toda la tarjeta es el enlace. La foto hace morfismo hacia el héroe del perfil
 * (`<ViewTransition>`), y vuelve al regresar con un enlace.
 */
export function AllyCard({
  ally,
  size = 'md',
  sizes = '(min-width: 1280px) 25vw, (min-width: 1024px) 33vw, (min-width: 640px) 50vw, 90vw',
  index = 0,
  reveal = 'slide',
  className,
}: {
  ally: AllyCardData;
  /** `lg`: nombre en `display-m` (destacados). `md`: catálogo y listas. */
  size?: 'lg' | 'md';
  sizes?: string;
  index?: number;
  reveal?: RevealVariant;
  className?: string;
}) {
  const t = useTranslations('sections.card');
  const types = useTranslations('allyTypes');
  const zoneLabel =
    ally.zones.length === 0
      ? null
      : ally.zones.length === 1
        ? ally.zones[0]
        : t('zonesMore', { zone: ally.zones[0]!, count: ally.zones.length - 1 });

  return (
    <Reveal variant={reveal} index={index} className={className}>
      <Link href={ally.href} className="group block outline-offset-4">
        <ViewTransition name={allyPhotoTransitionName(ally.slug)} share="ally-photo" default="none">
          <div className="relative">
            {ally.image ? (
              <Photo image={{ ...ally.image, alt: '' }} ratio="4/5" sizes={sizes} zoom />
            ) : (
              <BrandFrame ratio="4/5" monogram={initialsOf(ally.name)} />
            )}
            {ally.secondaryImage && (
              <div className="swap-media absolute inset-0">
                <Photo image={{ ...ally.secondaryImage, alt: '' }} sizes={sizes} zoom />
              </div>
            )}
          </div>
        </ViewTransition>

        <div className="border-b border-(--tone-line) pt-5 pb-5">
          <p className="label text-(--tone-accent)">
            {types(ally.type)}
            {/* La zona en el tono atenuado (con `opacity-80` sobre el dorado quedaba en 3.36:1 sobre crema). */}
            {zoneLabel && <span className="text-(--tone-muted)"> · {zoneLabel}</span>}
          </p>
          <h3
            className={clsx(
              'mt-2 font-display',
              size === 'lg'
                ? 'text-display-m'
                : 'text-[clamp(1.375rem,1rem+1vw,2rem)] leading-[1.1] font-normal tracking-[-0.015em]',
            )}
          >
            {ally.name}
          </h3>
          {ally.headline && (
            <p className="mt-2 line-clamp-2 text-sm text-(--tone-muted)">{ally.headline}</p>
          )}
          <div className="mt-4 flex items-end justify-between gap-4">
            <div className="min-w-0 space-y-1">
              <p className="tabular text-sm">
                {ally.estimate ? (
                  t.rich(ally.estimate.fromTotal ? 'estimateFrom' : 'estimate', {
                    guests: ally.estimate.guests,
                    price: ally.estimate.total,
                    strong: (chunks) => <strong className="font-semibold">{chunks}</strong>,
                  })
                ) : ally.priceFrom ? (
                  t.rich('from', {
                    price: ally.priceFrom,
                    strong: (chunks) => <strong className="font-semibold">{chunks}</strong>,
                  })
                ) : (
                  <span className="text-(--tone-muted)">{t('noPrice')}</span>
                )}
              </p>
              <p className="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-(--tone-muted)">
                {ally.rating ? (
                  <span className="inline-flex items-center gap-1">
                    <span aria-hidden="true" className="text-(--tone-accent)">
                      ★
                    </span>
                    {t('rating', {
                      average: ally.rating.average.toFixed(1),
                      count: ally.rating.count,
                    })}
                  </span>
                ) : (
                  <span>{t('new')}</span>
                )}
                <span className="inline-flex items-center gap-1">
                  <CheckIcon />
                  {t('verified')}
                </span>
              </p>
            </div>
            <span
              aria-hidden="true"
              className="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-full border border-(--tone-line-strong) transition-colors duration-300 group-hover:border-brand-500 group-hover:bg-brand-500 group-hover:text-night group-focus-visible:border-brand-500 group-focus-visible:bg-brand-500 group-focus-visible:text-night"
            >
              <Arrow />
            </span>
          </div>
        </div>
      </Link>
    </Reveal>
  );
}

export function CheckIcon({ className }: { className?: string }) {
  return (
    <svg
      aria-hidden="true"
      viewBox="0 0 16 16"
      fill="none"
      stroke="currentColor"
      strokeWidth="1.5"
      className={className ?? 'h-3.5 w-3.5 text-(--tone-accent)'}
    >
      <circle cx="8" cy="8" r="6.5" />
      <path d="m5.2 8.2 1.9 1.9 3.7-4" strokeLinecap="round" strokeLinejoin="round" />
    </svg>
  );
}
