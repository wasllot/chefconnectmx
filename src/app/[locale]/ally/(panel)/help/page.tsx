import { BookOpen, Camera, Clock, HandCoins, Mail, MessageCircle, ShieldCheck } from 'lucide-react';
import { getTranslations, setRequestLocale } from 'next-intl/server';
import { percent } from '@/components/panel/format';
import { PageHeader, SectionTitle } from '@/components/panel/page-header';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import type { Locale } from '@/domain/shared/types';
import { getContainer } from '@/infrastructure/container';
import { requireStudio } from '@/web/panel/ally-studio';
import { panelMetadata } from '@/web/panel/page-metadata';

export const dynamic = 'force-dynamic';
export const generateMetadata = panelMetadata('panel.nav.help');

const GUIDES = [
  { key: 'profile', icon: BookOpen },
  { key: 'photos', icon: Camera },
  { key: 'requests', icon: Clock },
  { key: 'payments', icon: HandCoins },
] as const;

const FAQ = ['respond', 'reject', 'cancel', 'payout', 'claims', 'outside'] as const;

/**
 * Ayuda del aliado (A-13): guías cortas para un buen perfil y fotos, cómo responder a tiempo, cómo se paga, preguntas
 * frecuentes con las reglas vigentes y los canales de contacto.
 */
export default async function AllyHelpPage({ params }: { params: Promise<{ locale: Locale }> }) {
  const { locale } = await params;
  setRequestLocale(locale);
  await requireStudio(locale, '/ally/help');

  const t = await getTranslations('panel.help');
  const { rules, config } = await getContainer();
  const whatsapp = config.env.WHATSAPP_NUMBER?.replace(/\D/g, '') ?? null;
  const values = {
    commission: percent(rules.commissionBps / 10_000, locale),
    payoutHours: rules.payoutDelayHours,
    responseHours: rules.responseWindowHours,
    urgentHours: rules.urgentWindowHours,
    minPhotos: rules.ally.minGalleryPhotos,
    minPackages: rules.packages.min,
    maxPackages: rules.packages.max,
    warnings: rules.ally.warningsBeforeRemoval,
    bioMin: rules.ally.bioWords.min,
    bioMax: rules.ally.bioWords.max,
  };

  return (
    <>
      <PageHeader title={t('title')} description={t('description')} />

      <section aria-labelledby="guides-title" className="mb-10">
        <SectionTitle id="guides-title" title={t('guides')} />
        <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
          {GUIDES.map(({ key, icon: Icon }) => (
            <Card key={key}>
              <CardHeader>
                <CardTitle className="flex items-center gap-2.5">
                  <span
                    aria-hidden="true"
                    className="flex size-9 items-center justify-center rounded-lg bg-night text-brand-300"
                  >
                    <Icon className="size-4" />
                  </span>
                  {t(`guide.${key}.title`)}
                </CardTitle>
              </CardHeader>
              <CardContent>
                <p className="text-sm leading-relaxed text-stone">
                  {t(`guide.${key}.body`, values)}
                </p>
              </CardContent>
            </Card>
          ))}
        </div>
      </section>

      <div className="grid gap-6 xl:grid-cols-[minmax(0,1fr)_360px]">
        <section aria-labelledby="faq-title">
          <SectionTitle id="faq-title" title={t('faqTitle')} />
          <div className="divide-y divide-line overflow-hidden rounded-2xl border border-line bg-white">
            {FAQ.map((key) => (
              <details key={key} className="group">
                <summary className="flex min-h-14 cursor-pointer list-none items-center justify-between gap-4 px-5 text-sm font-semibold text-ink hover:bg-cream/60 focus-visible:bg-cream/60 [&::-webkit-details-marker]:hidden">
                  {t(`faq.${key}.q`)}
                  <span
                    aria-hidden="true"
                    className="text-lg leading-none text-brand-700 transition-transform group-open:rotate-45"
                  >
                    +
                  </span>
                </summary>
                <p className="px-5 pb-5 text-sm leading-relaxed text-stone">
                  {t(`faq.${key}.a`, values)}
                </p>
              </details>
            ))}
          </div>
        </section>

        <aside aria-labelledby="contact-title">
          <Card className="tone-dark grain relative overflow-hidden border-night bg-night text-cream">
            <CardHeader>
              <CardTitle id="contact-title" className="flex items-center gap-2 text-cream">
                <ShieldCheck className="size-4 text-brand-300" aria-hidden="true" />
                {t('contactTitle')}
              </CardTitle>
            </CardHeader>
            <CardContent className="space-y-4">
              <p className="text-sm leading-relaxed text-cream/75">{t('contactBody')}</p>
              <div className="flex flex-col gap-2">
                <Button asChild variant="primary">
                  <a href={`mailto:${config.env.SUPPORT_EMAIL}`}>
                    <Mail aria-hidden="true" />
                    {config.env.SUPPORT_EMAIL}
                  </a>
                </Button>
                {whatsapp && (
                  <Button asChild variant="secondary">
                    <a href={`https://wa.me/${whatsapp}`} target="_blank" rel="noopener noreferrer">
                      <MessageCircle aria-hidden="true" />
                      {t('whatsapp')}
                    </a>
                  </Button>
                )}
              </div>
            </CardContent>
          </Card>
        </aside>
      </div>
    </>
  );
}
