import 'server-only';
import type { Metadata } from 'next';
import type { MessageKeys, Messages, NestedKeyOf } from 'next-intl';
import { getTranslations } from 'next-intl/server';
import { isLocale } from '@/domain/shared/types';

/** Clave de cualquier texto de `messages/*` (`panel.nav.bookings`, `seo.nav.redirects`…). */
export type TitleKey = MessageKeys<Messages, NestedKeyOf<Messages>>;

type PanelPageProps = {
  readonly params: Promise<{
    readonly locale: string;
    readonly [segment: string]: string | string[] | undefined;
  }>;
};

/**
 * `generateMetadata` de una pantalla de los paneles: su título en la pestaña. Las claves se unen de la más específica a la
 * más general («Redirecciones · SEO») y el diseño del área agrega el resto («… · Administración · ChefConnectMX», ver la
 * plantilla de título de `admin/layout.tsx` y `ally/(panel)/layout.tsx`). `param` antepone un segmento de la ruta (el folio
 * en el detalle de una reserva). Los paneles nunca se indexan.
 *
 * La pantalla que vive en la misma carpeta que el diseño del área (`/admin`) no recibe su plantilla (Next la aplica solo a
 * los segmentos hijos): esa pasa `area` y el título se arma completo.
 *
 * Uso (una sola línea por página): `export const generateMetadata = panelMetadata(['seo.nav.redirects', 'panel.nav.seo']);`
 */
export function panelMetadata(
  keys: TitleKey | readonly TitleKey[],
  options: { readonly param?: string; readonly area?: 'admin' | 'ally' } = {},
): (props: PanelPageProps) => Promise<Metadata> {
  return async ({ params }) => {
    const all = await params;
    // Tipado a mano: inferir el traductor sin espacio de nombres sobre TODOS los mensajes rebasa el límite de complejidad de
    // TypeScript (TS2590) en cuanto crecen los textos; las claves ya llegan validadas como `TitleKey`.
    const t = (await getTranslations(
      isLocale(all.locale) ? { locale: all.locale } : undefined,
    )) as unknown as (key: TitleKey) => string;
    const raw = options.param ? all[options.param] : undefined;
    const prefix = typeof raw === 'string' && raw !== '' ? [safeDecode(raw)] : [];
    const parts = [...prefix, ...(typeof keys === 'string' ? [keys] : keys).map((key) => t(key))];
    const title = options.area
      ? {
          absolute: [...parts, t(`panel.shell.area.${options.area}`), t('meta.siteName')].join(
            ' · ',
          ),
        }
      : parts.join(' · ');
    return { title, robots: { index: false, follow: false } };
  };
}

function safeDecode(value: string): string {
  try {
    return decodeURIComponent(value);
  } catch {
    return value;
  }
}
