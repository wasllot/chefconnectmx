'use client';

import { useServerInsertedHTML } from 'next/navigation';
import { useLayoutEffect, useRef } from 'react';
import { MOTION_BOOT_SCRIPT } from './motion-script';

declare global {
  interface Window {
    /** Clases que el script de arranque dejó en <html> (ver `motion-script.ts`). */
    __ccMotionBoot?: string[];
  }
}

/**
 * Arranque de la capa de movimiento antes del primer pintado, sin `<script>` dentro del árbol de React.
 *
 * Sigue la guía de Next 16 para scripts que actúan sobre el documento ("Preventing flash before hydration" y
 * `useServerInsertedHTML`): el script se devuelve desde `useServerInsertedHTML` (una sola vez, con una bandera `useRef`),
 * así Next lo escribe en el <head> del HTML inicial y React nunca crea ni hidrata ese `<script>` (no hay aviso
 * "Encountered a script tag"). Como cualquier script en línea, solo corre en la carga completa del documento: la clase
 * que pone en <html> persiste entre navegaciones del cliente.
 *
 * En desarrollo, el remontaje de Strict Mode deja <html> solo con los atributos que maneja React y borra las clases del
 * script; el `useLayoutEffect` (antes del pintado) las repone. En producción no hace nada.
 */
export function MotionBoot() {
  const inserted = useRef(false);
  useServerInsertedHTML(() => {
    if (inserted.current) return null;
    inserted.current = true;
    return <script id="cc-motion-boot" dangerouslySetInnerHTML={{ __html: MOTION_BOOT_SCRIPT }} />;
  });

  useLayoutEffect(() => {
    const classes = window.__ccMotionBoot;
    if (!classes) return;
    const root = document.documentElement;
    for (const name of classes) {
      if (!root.classList.contains(name)) root.classList.add(name);
    }
  }, []);

  return null;
}
