import { Download, FileSpreadsheet } from 'lucide-react';
import { getTranslations, setRequestLocale } from 'next-intl/server';
import { ADMIN_TABLES } from '@/application/read-models/panels';
import { MoneyTabs } from '@/components/panel/money-tabs';
import { PageHeader, SectionTitle } from '@/components/panel/page-header';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/field';
import type { Locale } from '@/domain/shared/types';
import { requireUser } from '@/web/session';
import { panelMetadata } from '@/web/panel/page-metadata';

export const dynamic = 'force-dynamic';
export const generateMetadata = panelMetadata(['panel.crumbs.exports', 'panel.nav.money']);

/** Tablas cuyo periodo se puede acotar (las demás se exportan completas). */
const DATED = new Set(['bookings', 'refunds', 'payouts', 'audit']);

/**
 * Exportaciones CSV para contabilidad y análisis: cada tabla del panel (con periodo opcional) y los archivos de
 * liquidaciones de siempre. Los archivos se descargan a través del servidor web; el navegador nunca ve el token.
 */
export default async function AdminExportsPage({
  params,
}: {
  params: Promise<{ locale: Locale }>;
}) {
  const { locale } = await params;
  setRequestLocale(locale);
  await requireUser(locale, '/admin/money/exports', ['admin']);

  const t = await getTranslations('panel.exports');
  const legacy = await getTranslations('admin.payouts');

  return (
    <>
      <PageHeader title={t('title')} description={t('description')}>
        <MoneyTabs />
      </PageHeader>

      <section aria-labelledby="payout-files" className="mb-10">
        <SectionTitle
          id="payout-files"
          title={t('payoutFiles')}
          description={t('payoutFilesHint')}
        />
        <div className="grid gap-4 md:grid-cols-2">
          {(['due', 'paid'] as const).map((kind) => (
            <Card key={kind}>
              <CardHeader>
                <div>
                  <CardTitle>{kind === 'due' ? legacy('csvDue') : legacy('csvPaid')}</CardTitle>
                  <CardDescription>{t(`payouts.${kind}`)}</CardDescription>
                </div>
                <Button asChild size="sm">
                  <a href={`/api/admin/payouts.csv?kind=${kind}`} download>
                    <Download aria-hidden="true" />
                    {t('download')}
                  </a>
                </Button>
              </CardHeader>
              <CardContent />
            </Card>
          ))}
        </div>
      </section>

      <section aria-labelledby="table-files">
        <SectionTitle id="table-files" title={t('tables')} description={t('tablesHint')} />
        <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
          {ADMIN_TABLES.map((table) => (
            <Card key={table} className="flex flex-col">
              <CardHeader>
                <div className="flex items-start gap-3">
                  <span
                    aria-hidden="true"
                    className="flex size-9 shrink-0 items-center justify-center rounded-lg bg-night text-brand-300"
                  >
                    <FileSpreadsheet className="size-4" />
                  </span>
                  <div>
                    <CardTitle>{t(`names.${table}`)}</CardTitle>
                    <CardDescription>{t(`hints.${table}`)}</CardDescription>
                  </div>
                </div>
              </CardHeader>
              <CardContent className="mt-auto">
                <form method="get" action={`/api/panel/export/${table}`} className="space-y-3">
                  {DATED.has(table) && (
                    <div className="grid grid-cols-2 gap-2">
                      <label>
                        <span className="mb-1 block text-xs text-stone">{t('from')}</span>
                        <Input type="date" name="from" className="h-9 text-xs" />
                      </label>
                      <label>
                        <span className="mb-1 block text-xs text-stone">{t('to')}</span>
                        <Input type="date" name="to" className="h-9 text-xs" />
                      </label>
                    </div>
                  )}
                  <Button type="submit" variant="secondary" size="sm" className="w-full">
                    <Download aria-hidden="true" />
                    {t('download')}
                  </Button>
                </form>
              </CardContent>
            </Card>
          ))}
        </div>
      </section>
    </>
  );
}
