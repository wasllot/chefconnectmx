'use client';

import { useEffect, useRef } from 'react';

/**
 * «Cómo funciona» editorial (02 §6.6): marca como activo el paso que cruza el centro de la pantalla, cruza la imagen
 * pegajosa correspondiente (fundido de 700 ms, CSS) y alarga el filete de progreso. Un solo IntersectionObserver; sin
 * escuchar el scroll. Sin JS, el primer paso y su imagen quedan activos y todos los pasos se leen completos.
 */
export function StepsSync() {
  const ref = useRef<HTMLSpanElement>(null);

  useEffect(() => {
    const root = ref.current?.closest<HTMLElement>('[data-steps]');
    if (!root) return;
    const steps = Array.from(root.querySelectorAll<HTMLElement>('[data-step]'));
    const images = Array.from(root.querySelectorAll<HTMLElement>('[data-step-image]'));
    if (steps.length === 0) return;

    const activate = (index: number) => {
      steps.forEach((step, i) => (step.dataset['active'] = String(i === index)));
      images.forEach((image, i) => (image.dataset['active'] = String(i === index)));
      root.style.setProperty('--step-progress', String((index + 1) / steps.length));
    };

    const observer = new IntersectionObserver(
      (entries) => {
        for (const entry of entries) {
          if (entry.isIntersecting) activate(steps.indexOf(entry.target as HTMLElement));
        }
      },
      { rootMargin: '-45% 0px -45% 0px', threshold: 0 },
    );
    steps.forEach((step) => observer.observe(step));
    activate(0);
    return () => observer.disconnect();
  }, []);

  return <span ref={ref} hidden />;
}
