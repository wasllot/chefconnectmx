'use client';

import { useEffect } from 'react';

/** Los `<title>` del documento (los de un SVG no cuentan). */
const titles = () =>
  [...document.getElementsByTagName('title')].filter((title) => !title.closest('svg'));

/**
 * Mitigación de los metadatos en streaming de Next 16 (ver docs/SEO-ANALISIS.md §4). En una navegación del cliente (enlace o
 * redirección de una Server Action, como registrarse con `next` hacia un perfil) React quita el `<title>` de la página
 * anterior al pintar la nueva, y el de la nueva llega después, cuando termina su `generateMetadata` (en el perfil, cuando
 * responde la API). Mientras tanto la pestaña se queda sin título y muestra la URL; si el título de la página no llegara, se
 * quedaría así hasta la siguiente navegación.
 *
 * Si al navegar el documento se queda sin `<title>`, se pone uno provisional con el título del sitio, y se quita en cuanto
 * aparece el de la página (React lo inserta antes que cualquier otro, así que el provisional nunca le gana). Solo reacciona
 * cuando se quita un título: en la carga inicial no hace nada.
 */
export function TitleFallback({ title }: { title: string }) {
  useEffect(() => {
    const head = document.head;
    let placeholder: HTMLTitleElement | null = null;
    const observer = new MutationObserver((mutations) => {
      const current = titles();
      // Si React lo adoptó y luego lo quitó al navegar, ya no es nuestro.
      if (placeholder && !placeholder.isConnected) placeholder = null;
      if (placeholder) {
        // Llegó el de la página: el provisional sobra.
        if (current.some((element) => element !== placeholder)) {
          placeholder.remove();
          placeholder = null;
        }
        return;
      }
      const removed = mutations.some((mutation) =>
        [...mutation.removedNodes].some((node) => node.nodeName === 'TITLE'),
      );
      if (!removed || current.length > 0) return;
      placeholder = document.createElement('title');
      placeholder.textContent = title;
      head.appendChild(placeholder);
    });
    observer.observe(head, { childList: true });
    return () => {
      observer.disconnect();
      placeholder?.remove();
    };
  }, [title]);
  return null;
}
