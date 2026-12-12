'use client';

import { useEffect, useRef } from 'react';

/**
 * Imagen que sigue al foco (02 §6.6, «Ocasiones»): al pasar el cursor o enfocar un `[data-follow]` de la misma lista,
 * activa su `[data-follow-image]` (fundido CSS de 600 ms). Funciona con teclado y no oculta contenido: la imagen es
 * decorativa y el texto siempre está visible.
 */
export function HoverFollow() {
  const ref = useRef<HTMLSpanElement>(null);

  useEffect(() => {
    const root = ref.current?.closest<HTMLElement>('[data-follow-root]');
    if (!root) return;
    // El marcador puede ser `display: contents`: se escucha en su elemento de lista.
    const items = Array.from(root.querySelectorAll<HTMLElement>('[data-follow]')).map(
      (marker) => marker.closest<HTMLElement>('li') ?? marker,
    );
    const images = Array.from(root.querySelectorAll<HTMLElement>('[data-follow-image]'));
    const activate = (index: number) =>
      images.forEach((image, i) => (image.dataset['active'] = String(i === index)));
    const cleanups = items.map((item, index) => {
      const on = () => activate(index);
      item.addEventListener('pointerenter', on);
      item.addEventListener('focusin', on);
      return () => {
        item.removeEventListener('pointerenter', on);
        item.removeEventListener('focusin', on);
      };
    });
    return () => cleanups.forEach((cleanup) => cleanup());
  }, []);

  return <span ref={ref} hidden />;
}
