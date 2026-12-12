'use client';

import { useTranslations } from 'next-intl';
import { BrandFrame } from '@/components/site/brand-frame';
import { ui } from '@/components/ui';
import { Link } from '@/i18n/navigation';

/** Error inesperado: mismo lenguaje que la 404, con "Reintentar" como acción principal. */
export default function ErrorPage({
  reset,
}: {
  error: Error & { digest?: string };
  reset: () => void;
}) {
  const t = useTranslations('error');
  const notFound = useTranslations('notFound');
  return (
    <section className="tone-dark grain bg-night">
      <div className="page-grid min-h-[70svh] items-center gap-y-10 py-(--section-y)">
        <div className="lg:col-span-7 lg:col-start-2">
          <p className="label text-brand-400">{t('label')}</p>
          <h1 className="mt-5 font-display text-display-l">{t('title')}</h1>
          <p className="measure mt-5 text-lead text-cream/80">{t('text')}</p>
          <div className="mt-9 flex flex-wrap items-center gap-x-8 gap-y-4">
            <button type="button" onClick={reset} className={ui.pillGold}>
              {t('retry')}
            </button>
            <Link href="/" className={`${ui.linkDraw} min-h-11`}>
              {notFound('home')}
            </Link>
          </div>
        </div>
        <div className="w-[min(60%,18rem)] lg:col-span-3 lg:col-start-10 lg:w-full">
          <BrandFrame ratio="3/4" arch />
        </div>
      </div>
    </section>
  );
}
