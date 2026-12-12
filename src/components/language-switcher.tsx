'use client';

import { clsx } from 'clsx';
import { useLocale, useTranslations } from 'next-intl';
import { useSearchParams } from 'next/navigation';
import { Fragment } from 'react';
import { Link, usePathname } from '@/i18n/navigation';
import { routing } from '@/i18n/routing';

/**
 * Cambia de idioma conservando la página actual (cada idioma tiene su propia URL, RF-20): `ES | EN` en mayúsculas
 * pequeñas; el idioma activo lleva el subrayado. Toma el color del texto que lo rodea.
 */
export function LanguageSwitcher({ className }: { className?: string }) {
  const current = useLocale();
  const pathname = usePathname();
  const query = Object.fromEntries(useSearchParams());
  const t = useTranslations('language');

  return (
    <nav aria-label={t('label')} className={clsx('flex items-center', className)}>
      {routing.locales.map((locale, index) => (
        <Fragment key={locale}>
          {index > 0 && (
            <span aria-hidden="true" className="px-1 opacity-40">
              |
            </span>
          )}
          <Link
            href={{ pathname, query }}
            locale={locale}
            lang={locale}
            hrefLang={locale}
            aria-current={locale === current ? 'true' : undefined}
            // El nombre accesible empieza con lo que se ve («ES · Español»): quien navega por voz dice lo que lee
            // (WCAG 2.5.3). Entre paréntesis no cuenta: axe y los lectores lo tratan como aclaración.
            aria-label={`${locale.toUpperCase()} · ${t(locale)}`}
            className={clsx(
              'link-draw inline-flex min-h-11 min-w-8 items-center justify-center text-xs font-semibold tracking-[0.14em] uppercase',
              locale === current ? 'opacity-100' : 'opacity-70 hover:opacity-100',
            )}
          >
            {locale}
          </Link>
        </Fragment>
      ))}
    </nav>
  );
}
