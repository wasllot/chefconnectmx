'use client';

import { useEffect, useRef } from 'react';

const QUERY = '(min-width: 64rem) and (pointer: fine) and (prefers-reduced-motion: no-preference)';
/** Suavizado del scroll (≈ 0.6 s para alcanzar la posición, como un `scrub` de 0.8). */
const EASE = 0.09;

/**
 * Motor del héroe «campana» (≈ 0.7 KB): escribe `--p` (apertura del arco, 0 → 1 en el 70 % del recorrido) y `--t`
 * (salida del titular, 0 → 1 en el 35 %) en `.hero-campana`. Solo escucha el scroll mientras el héroe está en vista,
 * con `passive` y `requestAnimationFrame`; no hace nada en móvil, con puntero táctil, con movimiento reducido o sin la
 * clase `js-motion`. El CSS (globals.css) traduce las variables a `clip-path`, `transform` y `opacity`.
 */
export function HeroScrub() {
  const ref = useRef<HTMLSpanElement>(null);

  useEffect(() => {
    const hero = ref.current?.closest<HTMLElement>('.hero-campana');
    if (!hero || !document.documentElement.classList.contains('js-motion')) return;
    const media = window.matchMedia(QUERY);

    let target = 0;
    let current = 0;
    let frame = 0;
    let listening = false;

    const write = (value: number) => {
      hero.style.setProperty('--p', Math.min(1, value / 0.7).toFixed(4));
      hero.style.setProperty('--t', Math.min(1, value / 0.35).toFixed(4));
    };
    const measure = () => {
      const rect = hero.getBoundingClientRect();
      const range = rect.height - window.innerHeight;
      target = range > 0 ? Math.min(1, Math.max(0, -rect.top / range)) : 0;
    };
    const tick = () => {
      current += (target - current) * EASE;
      if (Math.abs(target - current) < 0.0005) current = target;
      write(current);
      frame = current === target ? 0 : requestAnimationFrame(tick);
    };
    const onScroll = () => {
      measure();
      if (!frame) frame = requestAnimationFrame(tick);
    };
    const start = () => {
      if (listening || !media.matches) return;
      listening = true;
      window.addEventListener('scroll', onScroll, { passive: true });
      window.addEventListener('resize', onScroll, { passive: true });
      onScroll();
    };
    const stop = () => {
      if (!listening) return;
      listening = false;
      window.removeEventListener('scroll', onScroll);
      window.removeEventListener('resize', onScroll);
    };

    const visibility = new IntersectionObserver(([entry]) => {
      if (entry?.isIntersecting) start();
      else stop();
    });
    visibility.observe(hero);
    const onMedia = () => {
      if (!media.matches) {
        stop();
        cancelAnimationFrame(frame);
        frame = 0;
        hero.style.removeProperty('--p');
        hero.style.removeProperty('--t');
      } else start();
    };
    media.addEventListener('change', onMedia);

    return () => {
      stop();
      visibility.disconnect();
      media.removeEventListener('change', onMedia);
      cancelAnimationFrame(frame);
    };
  }, []);

  return <span ref={ref} hidden />;
}
