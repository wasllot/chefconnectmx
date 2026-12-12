import { getTranslations } from 'next-intl/server';
import { BrandFrame } from '@/components/site/brand-frame';
import { Arrow } from '@/components/site/smart-link';
import { ui } from '@/components/ui';
import { Link } from '@/i18n/navigation';

/** 404: bloque oscuro con el titular a la izquierda y el arco de marca a la derecha (sin animaciones). */
export default async function NotFound() {
  const t = await getTranslations('notFound');
  return (
    <section className="tone-dark grain bg-night">
      <div className="page-grid min-h-[70svh] items-center gap-y-10 py-(--section-y)">
        <div className="lg:col-span-7 lg:col-start-2">
          <p className="label text-brand-400">{t('label')}</p>
          <h1 className="mt-5 font-display text-display-l">{t('title')}</h1>
          <p className="measure mt-5 text-lead text-cream/80">{t('text')}</p>
          <div className="mt-9 flex flex-wrap items-center gap-x-8 gap-y-4">
            <Link href="/" className={ui.pillGold}>
              {t('home')}
              <Arrow />
            </Link>
            <Link href="/allies" className={`${ui.linkDraw} min-h-11`}>
              {t('allies')}
            </Link>
          </div>
        </div>
        <div className="w-[min(60%,18rem)] lg:col-span-3 lg:col-start-10 lg:w-full">
          <BrandFrame ratio="3/4" arch monogram="404" />
        </div>
      </div>
    </section>
  );
}
