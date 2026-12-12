import { clsx } from 'clsx';
import Image from 'next/image';
import { BrandFrame } from '@/components/site/brand-frame';
import { cssVars } from '@/components/site/css-vars';
import { HeroScrub } from '@/components/site/hero-scrub';
import { RevealText } from '@/components/site/reveal';
import { Arrow, SmartLink } from '@/components/site/smart-link';
import { ui } from '@/components/ui';
import type { CtaLink, ImageRef, ListLink } from './types';
import { canOptimizeRemoteImage } from '@/lib/remote-images';

export interface HeroProps {
  /** Línea superior en dorado ("Bahía de Banderas · Puerto Vallarta"). */
  readonly eyebrow?: string;
  /** H1 (2–4 líneas). Es el único H1 de la página. */
  readonly title: string;
  /** Subtítulo (≤ 46 caracteres por línea). */
  readonly subtitle?: string;
  /** Botón dorado. */
  readonly primaryCta?: CtaLink;
  /** Enlace secundario con subrayado que se dibuja. */
  readonly secondaryCta?: CtaLink;
  /** Foto dentro del arco. Sin foto: marco de marca. Se precarga (LCP). */
  readonly image: ImageRef | null;
  /** Franja de garantías bajo el héroe (3 hechos cortos). */
  readonly facts?: readonly string[];
  /** Lista continua de zonas bajo la franja. */
  readonly zones?: readonly ListLink[];
  readonly zonesLabel?: string;
  /** Arco que se abre con el scroll en escritorio (por defecto sí). */
  readonly scrub?: boolean;
}

/**
 * Héroe «campana» (02 §6.6): fondo `noche` con grano, H1 enorme a la izquierda con máscara de revelado al cargar y la
 * foto dentro del arco de la campana a la derecha. En escritorio con puntero fino el arco se abre con el scroll hasta
 * cubrir la pantalla mientras el titular se retira; en móvil el arco queda estático encima del H1. Siempre oscuro.
 */
export function Hero({
  eyebrow,
  title,
  subtitle,
  primaryCta,
  secondaryCta,
  image,
  facts = [],
  zones = [],
  zonesLabel,
  scrub = true,
}: HeroProps) {
  return (
    <div className="tone-dark grain relative bg-night">
      <section
        aria-labelledby="hero-title"
        className="hero-campana relative"
        data-scrub={scrub && image ? '' : undefined}
      >
        {scrub && image && <HeroScrub />}
        <div className="hero-stage relative">
          <div className="page-grid min-h-[min(100svh,64rem)] content-center gap-y-8 pt-[calc(var(--header-h)+2rem)] pb-12 lg:min-h-[100svh] lg:pt-[calc(var(--header-h)+3rem)] lg:pb-16">
            <div
              aria-hidden="true"
              data-intro="image"
              className="hero-media arch relative order-first aspect-[4/5] w-[min(68%,22rem)] overflow-hidden bg-night sm:w-[min(52%,24rem)] lg:order-none lg:col-span-4 lg:col-start-9 lg:row-start-1 lg:aspect-[3/4] lg:w-full lg:self-center"
            >
              <div className="hero-arch-clip absolute inset-0">
                <div className="hero-arch-shift absolute inset-0">
                  <div className="reveal-scale absolute inset-0">
                    {image ? (
                      <Image
                        src={image.src}
                        alt=""
                        fill
                        // Es la imagen del LCP: carga inmediata y prioridad alta (con `preload` el navegador la pedía
                        // con prioridad baja, detrás del logotipo y las fuentes; Lighthouse: lcp-discovery-insight).
                        loading="eager"
                        fetchPriority="high"
                        sizes="(min-width: 1024px) 100vw, 70vw"
                        placeholder={typeof image.src === 'string' ? 'empty' : 'blur'}
                        // URL absoluta de la API: se optimiza si el host lo permite (ver `canOptimizeRemoteImage`).
                        unoptimized={
                          typeof image.src === 'string' &&
                          /^https?:/.test(image.src) &&
                          !canOptimizeRemoteImage(image.src)
                        }
                        className="object-cover"
                        style={image.position ? { objectPosition: image.position } : undefined}
                      />
                    ) : (
                      <BrandFrame />
                    )}
                  </div>
                </div>
                {/* Velo: garantiza el contraste del texto cuando el arco se abre a pantalla completa. */}
                <div className="hero-veil absolute inset-0 bg-[linear-gradient(90deg,rgb(10_10_10/0.78)_0%,rgb(10_10_10/0.35)_55%,rgb(10_10_10/0.1)_100%)] opacity-40" />
              </div>
            </div>

            <div className="hero-copy relative lg:col-span-6 lg:col-start-2 lg:row-start-1">
              {eyebrow && (
                <p data-intro="fade" className="label text-brand-400">
                  {eyebrow}
                </p>
              )}
              <RevealText
                as="h1"
                id="hero-title"
                mode="intro"
                text={title}
                className="mt-5 font-display text-display-hero lg:mt-7"
              />
              {subtitle && (
                <p
                  data-intro="fade"
                  style={cssVars({ '--i': 2 })}
                  className="mt-6 max-w-[46ch] text-lead text-cream/80 lg:mt-8"
                >
                  {subtitle}
                </p>
              )}
              {(primaryCta || secondaryCta) && (
                <div
                  data-intro="fade"
                  style={cssVars({ '--i': 3 })}
                  className="mt-8 flex flex-wrap items-center gap-x-8 gap-y-4 lg:mt-10"
                >
                  {primaryCta && (
                    <SmartLink href={primaryCta.href} className={ui.pillGold}>
                      {primaryCta.label}
                      <Arrow />
                    </SmartLink>
                  )}
                  {secondaryCta && (
                    <SmartLink
                      href={secondaryCta.href}
                      className={`${ui.linkDraw} min-h-11 text-cream`}
                    >
                      {secondaryCta.label}
                    </SmartLink>
                  )}
                </div>
              )}
            </div>
          </div>
        </div>
      </section>

      {(facts.length > 0 || zones.length > 0) && (
        <div className="relative border-t border-cream/12">
          {facts.length > 0 && (
            <ul className="page-grid">
              {facts.map((fact, index) => (
                <li
                  key={fact}
                  data-reveal="fade"
                  style={cssVars({ '--i': index })}
                  className={clsx(
                    'flex items-start gap-4 border-cream/12 py-5 text-sm text-cream/80 sm:col-span-4 lg:col-span-4 lg:py-7',
                    index === 0 && 'lg:col-start-1',
                    index > 0 && 'border-t sm:border-t-0 sm:border-l sm:pl-(--grid-gap)',
                    index === 2 &&
                      'sm:col-span-8 sm:border-t sm:border-l-0 sm:pl-0 lg:col-span-4 lg:border-t-0 lg:border-l lg:pl-(--grid-gap)',
                  )}
                >
                  <span className="numeral pt-0.5 text-base text-brand-400">
                    {String(index + 1).padStart(2, '0')}
                  </span>
                  <span>{fact}</span>
                </li>
              ))}
            </ul>
          )}
          {zones.length > 0 && (
            <div className="border-t border-cream/12">
              <div className="page-wrap flex flex-wrap items-center gap-x-6 gap-y-1 py-4">
                {zonesLabel && <p className="label mr-2 text-brand-400">{zonesLabel}</p>}
                {zones.map((zone) => (
                  <SmartLink
                    key={zone.href}
                    href={zone.href}
                    className="link-draw inline-flex min-h-11 items-center text-sm text-cream/80 hover:text-cream"
                  >
                    {zone.label}
                  </SmartLink>
                ))}
              </div>
            </div>
          )}
        </div>
      )}
    </div>
  );
}
