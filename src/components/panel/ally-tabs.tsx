import { getTranslations } from 'next-intl/server';
import { SectionTabs } from './section-tabs';

/** Pestañas de las secciones del aliado que agrupan varias pantallas (Menú, Perfil y Calendario). */
export async function AllyTabs({ section }: { section: 'menu' | 'profile' | 'calendar' }) {
  const t = await getTranslations('panel.allyTabs');
  const tabs =
    section === 'menu'
      ? [
          { href: '/ally/packages', label: t('packages'), prefix: true },
          { href: '/ally/dishes', label: t('dishes') },
        ]
      : section === 'profile'
        ? [
            { href: '/ally/profile', label: t('profile') },
            { href: '/ally/photos', label: t('photos') },
          ]
        : [
            { href: '/ally/calendar', label: t('calendar') },
            { href: '/ally/availability', label: t('availability') },
          ];
  return <SectionTabs label={t(`label.${section}`)} tabs={tabs} />;
}
