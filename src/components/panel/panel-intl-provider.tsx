import { NextIntlClientProvider } from 'next-intl';
import type { ReactNode } from 'react';

/**
 * Textos de los paneles para sus componentes de cliente. El diseño raíz solo manda al navegador los del sitio público
 * (sin las áreas `panel`, `cms` y `seo`, ≈ 120 KB que cada página pública cargaba sin usarlos); este proveedor, en los
 * diseños de `/admin` y `/ally`, vuelve a dar todos (en un componente de servidor los hereda de `i18n/request.ts`).
 */
export function PanelIntlProvider({ children }: { children: ReactNode }) {
  return <NextIntlClientProvider>{children}</NextIntlClientProvider>;
}
