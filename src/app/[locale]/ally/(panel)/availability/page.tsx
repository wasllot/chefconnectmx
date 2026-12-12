import { getTranslations, setRequestLocale } from 'next-intl/server';
import { AvailabilityEditor } from '@/components/availability-editor';
import { AllyTabs } from '@/components/panel/ally-tabs';
import { SubmitButton } from '@/components/panel/forms/action-dialog';
import { PageHeader } from '@/components/panel/page-header';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { FieldHint, Label, Textarea } from '@/components/ui/field';
import { formatTimeOfDay } from '@/domain/catalog/availability';
import type { Locale } from '@/domain/shared/types';
import { saveAvailabilityAction } from '@/web/actions/studio';
import { requireStudio } from '@/web/panel/ally-studio';
import { panelMetadata } from '@/web/panel/page-metadata';

export const dynamic = 'force-dynamic';
export const generateMetadata = panelMetadata(['panel.crumbs.availability', 'panel.nav.calendar']);

/** Disponibilidad: horario semanal (hora de México) y fechas bloqueadas; se ven reflejados en el calendario. */
export default async function AllyAvailabilityPage({
  params,
}: {
  params: Promise<{ locale: Locale }>;
}) {
  const { locale } = await params;
  setRequestLocale(locale);
  const { view } = await requireStudio(locale, '/ally/availability');

  const t = await getTranslations('studio.availability');
  const p = await getTranslations('panel.availability');

  return (
    <>
      <PageHeader title={p('title')} description={t('intro')}>
        <AllyTabs section="calendar" />
      </PageHeader>

      <form action={saveAvailabilityAction.bind(null, locale)}>
        <div className="grid gap-6 xl:grid-cols-[minmax(0,1fr)_380px]">
          <Card>
            <CardHeader>
              <div>
                <CardTitle>{p('weekly')}</CardTitle>
                <CardDescription>{p('weeklyHint')}</CardDescription>
              </div>
            </CardHeader>
            <CardContent>
              <AvailabilityEditor
                initial={view.windows.map((w) => ({
                  day: w.isoWeekday,
                  start: formatTimeOfDay(w.startMinute),
                  end: formatTimeOfDay(w.endMinute),
                }))}
              />
            </CardContent>
          </Card>
          <Card>
            <CardHeader>
              <div>
                <CardTitle>{t('blocked')}</CardTitle>
                <CardDescription>{p('blockedHint')}</CardDescription>
              </div>
            </CardHeader>
            <CardContent>
              <Label htmlFor="blocked" className="sr-only">
                {t('blocked')}
              </Label>
              <Textarea
                id="blocked"
                name="blocked"
                rows={8}
                defaultValue={view.blockedDates.join('\n')}
                className="font-mono"
              />
              <FieldHint>{t('blockedHint')}</FieldHint>
            </CardContent>
          </Card>
        </div>
        <div className="sticky bottom-20 z-10 mt-6 flex justify-end lg:bottom-4">
          <div className="rounded-2xl border border-line bg-white/95 p-2 shadow-lg backdrop-blur">
            <SubmitButton label={t('save')} />
          </div>
        </div>
      </form>
    </>
  );
}
