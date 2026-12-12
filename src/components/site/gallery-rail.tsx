'use client';

import { clsx } from 'clsx';
import { useTranslations } from 'next-intl';
import { useEffect, useRef, useState, type ReactNode } from 'react';

/**
 * Riel horizontal con `scroll-snap` (02 §6.6): sangra por la derecha, se desplaza con el dedo, la rueda, las flechas
 * del teclado (cuando tiene el foco) y los botones; el contador "03 / 12" usa numerales. Sin librería de carrusel:
 * el desplazamiento suave es el del navegador y con movimiento reducido es instantáneo.
 */
export function GalleryRail({
  label,
  children,
  className,
}: {
  /** Nombre accesible del riel (región desplazable). */
  label: string;
  children: ReactNode[];
  className?: string;
}) {
  const t = useTranslations('sections.gallery');
  const scroller = useRef<HTMLDivElement>(null);
  const list = useRef<HTMLUListElement>(null);
  const [current, setCurrent] = useState(1);
  const total = children.length;

  useEffect(() => {
    const root = scroller.current;
    const items = list.current ? (Array.from(list.current.children) as HTMLElement[]) : [];
    if (!root || items.length === 0) return;
    // La foto "actual" es la primera (más a la izquierda) que se ve al menos en un 60 %.
    const visible = new Set<number>();
    const observer = new IntersectionObserver(
      (entries) => {
        for (const entry of entries) {
          const index = items.indexOf(entry.target as HTMLElement);
          if (entry.isIntersecting) visible.add(index);
          else visible.delete(index);
        }
        if (visible.size > 0) setCurrent(Math.min(...visible) + 1);
      },
      { root, threshold: 0.6 },
    );
    items.forEach((item) => observer.observe(item));
    return () => observer.disconnect();
  }, [total]);

  const go = (direction: 1 | -1) => {
    const root = scroller.current;
    const target = list.current?.children[
      Math.min(total - 1, Math.max(0, current - 1 + direction))
    ] as HTMLElement | undefined;
    if (!root || !target) return;
    const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const padding = parseFloat(getComputedStyle(root).paddingLeft) || 0;
    root.scrollTo({ left: target.offsetLeft - padding, behavior: reduced ? 'auto' : 'smooth' });
  };

  const pad = (n: number) => String(n).padStart(2, '0');

  return (
    <div className={className}>
      <div
        ref={scroller}
        role="region"
        aria-label={label}
        tabIndex={0}
        onKeyDown={(event) => {
          if (event.key === 'ArrowRight') {
            event.preventDefault();
            go(1);
          } else if (event.key === 'ArrowLeft') {
            event.preventDefault();
            go(-1);
          }
        }}
        className="no-scrollbar relative snap-x snap-mandatory overflow-x-auto scroll-smooth px-(--page-margin) pb-2 outline-offset-[-2px] motion-reduce:scroll-auto"
      >
        <ul ref={list} className="flex w-max gap-(--grid-gap)">
          {children.map((child, index) => (
            <li key={index} className="shrink-0 snap-start scroll-ml-(--page-margin)">
              {child}
            </li>
          ))}
        </ul>
      </div>
      {total > 1 && (
        <div className="page-wrap mt-6 flex items-center justify-between gap-6">
          <p className="numeral text-lg" aria-live="polite">
            <span className="sr-only">{t('counter', { current, total })}</span>
            <span aria-hidden="true">
              <span className="text-(--tone-accent)">{pad(current)}</span>
              <span className="text-(--tone-muted)"> / {pad(total)}</span>
            </span>
          </p>
          <div className="flex gap-3">
            {(
              [
                [-1, t('prev'), 'M15 6l-6 6 6 6'],
                [1, t('next'), 'M9 6l6 6-6 6'],
              ] as const
            ).map(([direction, text, path]) => (
              <button
                key={direction}
                type="button"
                onClick={() => go(direction)}
                disabled={direction === -1 ? current <= 1 : current >= total}
                aria-label={text}
                className={clsx(
                  'inline-flex h-12 w-12 items-center justify-center rounded-full border border-(--tone-line-strong) transition-colors duration-300',
                  'enabled:hover:border-brand-500 enabled:hover:bg-brand-500 enabled:hover:text-night disabled:opacity-35',
                )}
              >
                <svg
                  aria-hidden="true"
                  viewBox="0 0 24 24"
                  fill="none"
                  stroke="currentColor"
                  strokeWidth="1.25"
                  className="h-5 w-5"
                >
                  <path d={path} strokeLinecap="round" strokeLinejoin="round" />
                </svg>
              </button>
            ))}
          </div>
        </div>
      )}
    </div>
  );
}
