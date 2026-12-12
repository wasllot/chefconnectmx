import type { ReactNode } from 'react';
import { ApplyFrame } from '@/components/panel/apply-frame';
import { PanelIntlProvider } from '@/components/panel/panel-intl-provider';

/**
 * `/ally/*`: el panel del aliado vive en el grupo `(panel)` con su propio marco; la solicitud de alta (`/ally/apply`,
 * del frente público) conserva el contenedor de página que tenía. Aquí se dan los textos de los paneles a todo `/ally`
 * (`PanelIntlProvider`): el diseño raíz solo manda los del sitio público.
 */
export default function AllyLayout({ children }: { children: ReactNode }) {
  return (
    <PanelIntlProvider>
      <ApplyFrame>{children}</ApplyFrame>
    </PanelIntlProvider>
  );
}
