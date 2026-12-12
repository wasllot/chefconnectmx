'use client';

import { useEffect } from 'react';
import { usePathname, useRouter } from '@/i18n/navigation';
import { isPanelPath } from '@/web/surface';

/**
 * Va en el diseño raíz cuando la petición fue de un panel (sin encabezado ni pie del sitio). Next no vuelve a pintar el
 * diseño raíz en una navegación del cliente, así que al salir del panel a una página pública («Ver sitio», el perfil público,
 * cerrar sesión, el botón Atrás) la página llegaría sin ellos: en cuanto la ruta deja de ser de un panel, se pide de nuevo
 * al servidor (`router.refresh()`), que ya la marca como del sitio y pinta el diseño completo.
 *
 * Al revés (del sitio a un panel) no hace falta: el encabezado y el pie siguen ahí y `panel.css` los oculta.
 */
export function SiteChromeGuard() {
  const pathname = usePathname();
  const router = useRouter();
  useEffect(() => {
    if (!isPanelPath(pathname)) router.refresh();
  }, [pathname, router]);
  return null;
}
