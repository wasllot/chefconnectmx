'use client';

import { createContext, useContext, type ReactNode } from 'react';
import type { CmsMediaRef } from '@/application/read-models/cms';
import type { Locale } from '@/domain/shared/types';
import type { BlockContext } from '../blocks/context';
import { BlockView } from '../blocks/views';

/**
 * Contexto del lienzo del editor: lo que los bloques necesitan para pintarse igual que en el sitio (medios elegidos,
 * datos dinámicos, idioma de la página). Puck pinta el lienzo en un iframe con un portal de React, así que el contexto
 * llega a los bloques.
 */
const BlockContextValue = createContext<BlockContext | null>(null);

export interface EditorEnvironment {
  /** Idioma de la página que se edita (no el del panel). */
  readonly locale: Locale;
  readonly siteOrigin: string;
  readonly mediaBaseUrl: string | null;
  /** Zonas del catálogo para el campo «zona» de los bloques dinámicos. */
  readonly zones: readonly { readonly slug: string; readonly name: string }[];
  /** Agrega al lienzo un medio recién elegido en un campo de imagen. */
  readonly registerMedia: (ref: CmsMediaRef) => void;
  /** Ruta pública de la página (para el panel SEO y los enlaces). */
  readonly pagePath: string;
}

const Environment = createContext<EditorEnvironment | null>(null);

export function EditorProviders({
  block,
  environment,
  children,
}: {
  block: BlockContext;
  environment: EditorEnvironment;
  children: ReactNode;
}) {
  return (
    <Environment.Provider value={environment}>
      <BlockContextValue.Provider value={block}>{children}</BlockContextValue.Provider>
    </Environment.Provider>
  );
}

export function useEditorEnvironment(): EditorEnvironment {
  const value = useContext(Environment);
  if (!value) throw new Error('useEditorEnvironment fuera del editor');
  return value;
}

/** Un bloque en el lienzo: la misma vista que el sitio público, con los avisos del editor. */
export function EditorBlock({ type, props }: { type: string; props: unknown }) {
  const ctx = useContext(BlockContextValue);
  if (!ctx) return null;
  return <BlockView type={type} props={props} ctx={ctx} />;
}
