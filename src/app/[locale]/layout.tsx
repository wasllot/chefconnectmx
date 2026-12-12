import type { Metadata, Viewport } from 'next';
import { NextIntlClientProvider, hasLocale } from 'next-intl';
import { getMessages, getTranslations, setRequestLocale } from 'next-intl/server';
import { Montserrat } from 'next/font/google';
import { headers } from 'next/headers';
import { notFound } from 'next/navigation';
import type { ReactNode } from 'react';
import { Analytics } from '@/components/analytics';
import { TitleFallback } from '@/components/seo/title-fallback';
import { MotionBoot } from '@/components/site/motion-boot';
import { MotionRuntime } from '@/components/site/motion-runtime';
import { SiteChromeGuard } from '@/components/site/site-chrome-guard';
import { SiteFooter } from '@/components/site/site-footer';
import { SiteHeader } from '@/components/site/site-header';
import { loadConfig } from '@/config/env';
import { MESSAGE_AREAS } from '@/i18n/request';
import { routing } from '@/i18n/routing';
import { seoVerification } from '@/web/seo/verification';
import { SITE_NAME, jsonLd, openGraphFor, pageAlternates, siteUrl } from '@/web/site';
import { SURFACE_HEADER } from '@/web/surface';
import '../globals.css';

/**
 * El diseño lee la configuración de entorno (identificadores de analítica, aviso de desarrollo) en cada solicitud:
 * ninguna página puede prerenderizarse en la compilación, donde las variables de producción no existen.
 */
export const dynamic = 'force-dynamic';

// Montserrat, la tipografía del sitio actual (autoalojada por Next: sin peticiones a Google desde el navegador).
// Archivo variable 100–900: los titulares usan el peso ligero (300) sin descargar nada más.
const montserrat = Montserrat({
  subsets: ['latin'],
  variable: '--font-montserrat',
  display: 'swap',
});
// Opción B de titulares (decisión D3, pendiente): descomentar, añadir `bodoni.variable` y la clase `display-bodoni`
// al <html>. Solo cambia `--font-display` (ver globals.css); no se carga por defecto.
// const bodoni = Bodoni_Moda({ subsets: ['latin'], variable: '--font-bodoni', display: 'swap' });

export const viewport: Viewport = { themeColor: '#000000' };

type Props = { children: ReactNode; params: Promise<{ locale: string }> };

export function generateStaticParams() {
  return routing.locales.map((locale) => ({ locale }));
}

export async function generateMetadata({ params }: Pick<Props, 'params'>): Promise<Metadata> {
  const { locale } = await params;
  if (!hasLocale(routing.locales, locale)) return {};
  const t = await getTranslations({ locale, namespace: 'meta' });
  // Códigos de verificación de buscadores del panel SEO (Google, Bing…); sin códigos (o si la API no responde), nada.
  const verification = await seoVerification();
  return {
    ...(verification ? { verification } : {}),
    metadataBase: new URL(siteUrl()),
    title: {
      default: `${t('siteName')} · ${t('defaultTitle')}`,
      template: `%s · ${t('siteName')}`,
    },
    description: t('defaultDescription'),
    alternates: pageAlternates(locale, () => ''),
    applicationName: SITE_NAME,
    openGraph: openGraphFor(locale),
    twitter: { card: 'summary_large_image' },
  };
}

export default async function LocaleLayout({ children, params }: Props) {
  const { locale } = await params;
  if (!hasLocale(routing.locales, locale)) notFound();
  setRequestLocale(locale);

  const nav = await getTranslations({ locale, namespace: 'nav' });
  const meta = await getTranslations({ locale, namespace: 'meta' });
  const { env } = loadConfig();
  // Los paneles tienen su propio marco: sin encabezado ni pie del sitio (ni sus llamadas a la API). Lo marca `proxy.ts`.
  const panel = (await headers()).get(SURFACE_HEADER) === 'panel';
  // Al navegador solo van los textos del sitio: los de paneles, editor y SEO (≈ 120 KB que inflaban el HTML de cada página
  // pública, Lighthouse) los da `PanelIntlProvider` en los diseños de `/admin` y `/ally`.
  const areas: readonly string[] = MESSAGE_AREAS;
  const siteMessages = Object.fromEntries(
    Object.entries(await getMessages()).filter(([key]) => !areas.includes(key)),
  );

  const organization = {
    '@context': 'https://schema.org',
    '@type': 'Organization',
    name: SITE_NAME,
    url: siteUrl(),
    logo: `${siteUrl()}/brand/pin.png`,
    email: env.SUPPORT_EMAIL,
    areaServed: [
      'San Pancho',
      'Sayulita',
      'Punta de Mita',
      'Bucerías',
      'Nuevo Nayarit',
      'Puerto Vallarta',
    ].map((name) => ({ '@type': 'Place', name })),
  };

  return (
    // `suppressHydrationWarning`: el script de arranque añade clases a <html> (capa de movimiento) antes de hidratar.
    <html
      lang={locale}
      data-scroll-behavior="smooth"
      className={montserrat.variable}
      suppressHydrationWarning
    >
      <body className="flex min-h-screen flex-col">
        {/* Primero del árbol (nada suspende antes): su script va al <head> del HTML inicial. */}
        <MotionBoot />
        <script
          type="application/ld+json"
          dangerouslySetInnerHTML={{ __html: jsonLd(organization) }}
        />
        <NextIntlClientProvider messages={siteMessages}>
          <a
            href="#contenido"
            className="sr-only focus:not-sr-only focus:absolute focus:left-3 focus:top-3 focus:z-50 focus:rounded focus:bg-white focus:px-3 focus:py-2"
          >
            {nav('skip')}
          </a>
          {panel ? <SiteChromeGuard /> : <SiteHeader />}
          <main id="contenido" className="flex-1">
            {children}
          </main>
          {!panel && <SiteFooter />}
          <MotionRuntime />
          {/* Título provisional mientras llega el de la página en una navegación (metadatos en streaming). */}
          <TitleFallback title={`${meta('siteName')} · ${meta('defaultTitle')}`} />
          <Analytics
            ids={{
              gaId: env.GA_MEASUREMENT_ID ?? null,
              metaPixelId: env.META_PIXEL_ID ?? null,
              adsId: env.GOOGLE_ADS_ID ?? null,
            }}
          />
        </NextIntlClientProvider>
      </body>
    </html>
  );
}
