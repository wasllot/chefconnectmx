import type { Metadata } from 'next';
import { getTranslations, setRequestLocale } from 'next-intl/server';
import { notFound } from 'next/navigation';
import { Alert } from '@/components/alert';
import { SoberPage } from '@/components/site/sober-page';
import { isLocale } from '@/domain/shared/types';
import { routing } from '@/i18n/routing';
import { getContainer } from '@/infrastructure/container';
import { CmsPageView } from '@/components/cms/render/cms-page';
import { cmsMetadata, cmsOverride } from '@/web/cms/page';
import { pageAlternates } from '@/web/site';

export const dynamic = 'force-dynamic';

const DOCUMENTS = ['terms', 'privacy'] as const;
type Doc = (typeof DOCUMENTS)[number];
const isDoc = (value: string): value is Doc => (DOCUMENTS as readonly string[]).includes(value);

type Props = { params: Promise<{ locale: string; doc: string }> };

export async function generateMetadata({ params }: Props): Promise<Metadata> {
  const { locale, doc } = await params;
  if (!isLocale(locale) || !isDoc(doc)) return {};
  const cms = await cmsOverride(locale, `/legal/${doc}`);
  if (cms) return cmsMetadata(cms);
  const t = await getTranslations({ locale, namespace: 'legal' });
  return {
    title: doc === 'terms' ? t('termsTitle') : t('privacyTitle'),
    alternates: pageAlternates(locale, () => `/legal/${doc}`),
  };
}

export function generateStaticParams() {
  return routing.locales.flatMap((locale) => DOCUMENTS.map((doc) => ({ locale, doc })));
}

/**
 * Los textos legales definitivos están en revisión con abogado (ver docs/ASSUMPTIONS.md). Esta página
 * existe para enlazarlos desde el registro y la solicitud de reserva, y para mostrar la versión vigente
 * que se registra junto con la fecha de aceptación (RF-21).
 */
export default async function LegalPage({ params }: Props) {
  const { locale, doc } = await params;
  if (!isLocale(locale) || !isDoc(doc)) notFound();
  setRequestLocale(locale);
  // El texto es editable en el CMS (plantilla `legal`); la versión vigente sigue en TERMS_VERSION / PRIVACY_VERSION.
  const cms = await cmsOverride(locale, `/legal/${doc}`);
  if (cms) return <CmsPageView page={cms.page} preview={cms.preview} />;

  const t = await getTranslations('legal');
  const { config } = await getContainer();
  const version = doc === 'terms' ? config.env.TERMS_VERSION : config.env.PRIVACY_VERSION;

  return (
    <SoberPage
      label={t('label')}
      title={doc === 'terms' ? t('termsTitle') : t('privacyTitle')}
      intro={<p className="tabular text-sm">{t('version', { version })}</p>}
    >
      <Alert tone="warning">{t('pending')}</Alert>
    </SoberPage>
  );
}
