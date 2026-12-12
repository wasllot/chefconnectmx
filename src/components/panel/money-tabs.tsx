import { getTranslations } from 'next-intl/server';
import { SectionTabs } from './section-tabs';

/** Pestañas de la sección Dinero (reembolsos y anomalías · liquidaciones · exportaciones). */
export async function MoneyTabs({ refunds, payouts }: { refunds?: number; payouts?: number }) {
  const t = await getTranslations('panel.money');
  return (
    <SectionTabs
      label={t('tabs')}
      tabs={[
        {
          href: '/admin/money',
          label: t('refundsTab'),
          ...(refunds !== undefined ? { count: refunds } : {}),
        },
        {
          href: '/admin/payouts',
          label: t('payoutsTab'),
          ...(payouts !== undefined ? { count: payouts } : {}),
        },
        { href: '/admin/money/exports', label: t('exportsTab') },
      ]}
    />
  );
}
