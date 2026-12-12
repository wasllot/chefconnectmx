import { getTranslations } from 'next-intl/server';
import { PanelPageSkeleton } from '@/components/panel/page-skeleton';

/** Mientras carga una pantalla del panel, el marco se queda y el contenido muestra su esqueleto. */
export default async function Loading() {
  const t = await getTranslations('panel.shell');
  return <PanelPageSkeleton label={t('loading')} />;
}
