import { getTranslations } from 'next-intl/server';
import { DEFAULT_LOCALE } from '@/domain/shared/types';
import { getContainer } from '@/infrastructure/container';
import { OCCASIONS } from '@/lib/occasions';
import { buildLlmsTxt } from '@/web/seo/robots';
import { siteUrl } from '@/web/site';

export const dynamic = 'force-dynamic';

/**
 * `llms.txt` (guía del sitio para modelos de lenguaje, llmstxt.org): el texto de los ajustes SEO o, si está vacío, uno
 * generado con las páginas principales, las zonas y las ocasiones.
 */
export async function GET(): Promise<Response> {
  const base = siteUrl();
  const locale = DEFAULT_LOCALE;
  let custom = '';
  let siteName = '';
  let zones: ReadonlyArray<{ readonly slug: string; readonly name: string }> = [];
  try {
    const { seo, catalog } = await getContainer();
    zones = await catalog.listZones();
    const settings = await seo.publicSettings();
    custom = settings.llmsTxt;
    siteName = settings.siteName;
  } catch {
    // Se genera con lo que haya.
  }

  const t = await getTranslations({ locale, namespace: 'seo.llms' });
  const meta = await getTranslations({ locale, namespace: 'meta' });
  const landing = await getTranslations({ locale, namespace: 'landing' });
  const url = (path: string) => `${base}/${locale}${path}`;

  const text = buildLlmsTxt(custom, {
    siteName: siteName || meta('siteName'),
    description: t('description'),
    sections: [
      {
        title: t('mainPages'),
        links: [
          { label: t('allies'), url: url('/allies'), note: t('alliesNote') },
          { label: t('howItWorks'), url: url('/how-it-works') },
          { label: t('guarantee'), url: url('/guarantee') },
          { label: t('verification'), url: url('/verification') },
          { label: t('faq'), url: url('/faq') },
          { label: t('becomeAlly'), url: url('/become-an-ally') },
        ],
      },
      {
        title: t('zones'),
        links: zones.map((zone) => ({ label: zone.name, url: url(`/zones/${zone.slug}`) })),
      },
      {
        title: t('occasions'),
        links: OCCASIONS.map((occasion) => ({
          label: landing(`occasions.${occasion}.title`),
          url: url(`/occasions/${occasion}`),
        })),
      },
      {
        title: t('english'),
        links: [{ label: t('englishSite'), url: `${base}/en` }],
      },
    ],
  });

  return new Response(text, {
    headers: {
      'Content-Type': 'text/plain; charset=utf-8',
      'Cache-Control': 'public, max-age=300',
    },
  });
}
