import {
  CalendarClock,
  ChefHat,
  FileCheck2,
  HandCoins,
  Info,
  Mail,
  Percent,
  ShieldAlert,
  type LucideIcon,
} from 'lucide-react';
import { getTranslations, setRequestLocale } from 'next-intl/server';
import type { ReactNode } from 'react';
import { percent } from '@/components/panel/format';
import { PageHeader } from '@/components/panel/page-header';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import type { Locale } from '@/domain/shared/types';
import { getContainer } from '@/infrastructure/container';
import { requireUser } from '@/web/session';
import { panelMetadata } from '@/web/panel/page-metadata';

export const dynamic = 'force-dynamic';
export const generateMetadata = panelMetadata('panel.nav.settings');

/**
 * Ajustes (solo lectura): las reglas de negocio vigentes tal como las informa la API en `GET /meta` y los datos de
 * contacto y versiones legales. Se cambian en la configuración de la API, no desde aquí: así nadie altera una regla
 * de dinero con un clic.
 */
export default async function AdminSettingsPage({
  params,
}: {
  params: Promise<{ locale: Locale }>;
}) {
  const { locale } = await params;
  setRequestLocale(locale);
  await requireUser(locale, '/admin/settings', ['admin']);

  const t = await getTranslations('panel.settings');
  const { rules, config, mediaBaseUrl } = await getContainer();
  const h = (hours: number) => t('hours', { count: hours });
  const d = (days: number) => t('days', { count: days });

  const groups: ReadonlyArray<{
    key: string;
    icon: LucideIcon;
    title: string;
    rows: ReadonlyArray<readonly [string, ReactNode]>;
  }> = [
    {
      key: 'money',
      icon: Percent,
      title: t('groups.money'),
      rows: [
        [t('rules.commission'), percent(rules.commissionBps / 10_000, locale, 2)],
        [t('rules.gatewayFee'), t(`bearer.${rules.gatewayFeeOnFulfilledBooking}`)],
        [t('rules.payoutDelay'), h(rules.payoutDelayHours)],
      ],
    },
    {
      key: 'bookings',
      icon: CalendarClock,
      title: t('groups.bookings'),
      rows: [
        [t('rules.leadTime'), h(rules.minLeadTimeHours)],
        [t('rules.responseWindow'), h(rules.responseWindowHours)],
        [t('rules.urgentThreshold'), h(rules.urgentThresholdHours)],
        [t('rules.urgentWindow'), h(rules.urgentWindowHours)],
      ],
    },
    {
      key: 'cancellation',
      icon: HandCoins,
      title: t('groups.cancellation'),
      rows: [
        [
          t('rules.fullRefund'),
          t('moreThan', { value: d(rules.cancellation.fullRefundMoreThanDays) }),
        ],
        [
          t('rules.partialRefund'),
          t('moreThan', { value: d(rules.cancellation.partialRefundMoreThanDays) }),
        ],
        [
          t('rules.partialRefundShare'),
          percent(rules.cancellation.partialRefundBps / 10_000, locale),
        ],
        [t('rules.reschedule'), t('months', { count: rules.cancellation.rescheduleWindowMonths })],
      ],
    },
    {
      key: 'claims',
      icon: ShieldAlert,
      title: t('groups.claims'),
      rows: [
        [t('rules.claimNoncompliance'), h(rules.claimWindowHours.noncompliance)],
        [t('rules.claimHealth'), h(rules.claimWindowHours.health)],
        [t('rules.claimDamage'), h(rules.claimWindowHours.damage)],
      ],
    },
    {
      key: 'allies',
      icon: ChefHat,
      title: t('groups.allies'),
      rows: [
        [t('rules.packages'), t('range', { min: rules.packages.min, max: rules.packages.max })],
        [t('rules.experience'), t('years', { count: rules.ally.minExperienceYears })],
        [
          t('rules.bioWords'),
          t('range', { min: rules.ally.bioWords.min, max: rules.ally.bioWords.max }),
        ],
        [t('rules.gallery'), String(rules.ally.minGalleryPhotos)],
        [t('rules.warnings'), String(rules.ally.warningsBeforeRemoval)],
      ],
    },
    {
      key: 'site',
      icon: Mail,
      title: t('groups.site'),
      rows: [
        [t('rules.supportEmail'), config.env.SUPPORT_EMAIL],
        [t('rules.whatsapp'), config.env.WHATSAPP_NUMBER ?? '—'],
        [t('rules.terms'), config.env.TERMS_VERSION],
        [t('rules.privacy'), config.env.PRIVACY_VERSION],
        [t('rules.media'), mediaBaseUrl],
      ],
    },
  ];

  return (
    <>
      <PageHeader title={t('title')} description={t('description')} />

      <div className="mb-6 flex items-start gap-3 rounded-2xl border border-info/20 bg-info/5 px-5 py-4 text-sm text-ink">
        <Info className="mt-0.5 size-4 shrink-0 text-info" aria-hidden="true" />
        <p>{t('readOnly')}</p>
      </div>

      <div className="grid gap-5 md:grid-cols-2 xl:grid-cols-3">
        {groups.map(({ key, icon: Icon, title, rows }) => (
          <Card key={key}>
            <CardHeader>
              <CardTitle className="flex items-center gap-2.5">
                <span
                  aria-hidden="true"
                  className="flex size-8 items-center justify-center rounded-lg bg-night text-brand-300"
                >
                  <Icon className="size-4" />
                </span>
                {title}
              </CardTitle>
            </CardHeader>
            <CardContent>
              <dl className="divide-y divide-line/70">
                {rows.map(([label, value]) => (
                  <div
                    key={label}
                    className="flex items-baseline justify-between gap-4 py-2.5 text-sm"
                  >
                    <dt className="text-stone">{label}</dt>
                    <dd className="text-right font-semibold break-all text-ink">{value}</dd>
                  </div>
                ))}
              </dl>
            </CardContent>
          </Card>
        ))}
        <Card className="md:col-span-2 xl:col-span-3">
          <CardHeader>
            <CardTitle className="flex items-center gap-2.5">
              <span
                aria-hidden="true"
                className="flex size-8 items-center justify-center rounded-lg bg-night text-brand-300"
              >
                <FileCheck2 className="size-4" />
              </span>
              {t('pending.title')}
            </CardTitle>
          </CardHeader>
          <CardContent>
            <ul className="grid gap-2 text-sm text-stone md:grid-cols-2">
              {(['d1', 'd7', 'd8'] as const).map((item) => (
                <li key={item} className="rounded-lg bg-cream px-3 py-2">
                  {t(`pending.${item}`)}
                </li>
              ))}
            </ul>
          </CardContent>
        </Card>
      </div>
    </>
  );
}
