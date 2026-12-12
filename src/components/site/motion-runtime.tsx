'use client';

import { useEffect } from 'react';

declare global {
  interface Window {
    __ccMotionReady?: boolean;
  }
}

/**
 * Un solo IntersectionObserver para toda la página: añade `is-in` a cada `[data-reveal]` cuando entra en vista (una
 * vez) y deja de observarlo. Un MutationObserver recoge los elementos nuevos tras una navegación del App Router.
 * Al llegar al final de la página se revela lo que quede (piezas del pie que nunca cruzan el margen inferior).
 */
export function MotionRuntime() {
  useEffect(() => {
    window.__ccMotionReady = true;
    const root = document.documentElement;
    if (!root.classList.contains('js-motion')) return;
    // La intro del héroe corre una sola vez por sesión: al terminar, tampoco se repite en navegaciones del cliente.
    const introDone = window.setTimeout(() => root.classList.add('cc-intro-seen'), 3200);

    const reveal = (element: Element) => element.classList.add('is-in');
    const observer = new IntersectionObserver(
      (entries) => {
        for (const entry of entries) {
          if (!entry.isIntersecting) continue;
          reveal(entry.target);
          observer.unobserve(entry.target);
        }
      },
      { rootMargin: '0px 0px -10% 0px', threshold: 0 },
    );

    const pending = () => document.querySelectorAll('[data-reveal]:not(.is-in)');
    const scan = () => pending().forEach((element) => observer.observe(element));

    let frame = 0;
    const mutations = new MutationObserver(() => {
      cancelAnimationFrame(frame);
      frame = requestAnimationFrame(scan);
    });
    mutations.observe(document.body, { childList: true, subtree: true });

    let ticking = false;
    const onScroll = () => {
      if (ticking) return;
      ticking = true;
      requestAnimationFrame(() => {
        ticking = false;
        const atBottom =
          window.innerHeight + window.scrollY >= document.documentElement.scrollHeight - 4;
        if (atBottom) pending().forEach(reveal);
      });
    };
    window.addEventListener('scroll', onScroll, { passive: true });

    scan();
    return () => {
      window.clearTimeout(introDone);
      observer.disconnect();
      mutations.disconnect();
      cancelAnimationFrame(frame);
      window.removeEventListener('scroll', onScroll);
    };
  }, []);

  return null;
}
