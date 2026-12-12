import { getTranslations } from 'next-intl/server';
import { LineIcon, type IconName } from '@/components/site/icons';
import { ui } from '@/components/ui';
import type { BusinessRules } from '@/domain/rules/business-rules';
import { Link } from '@/i18n/navigation';

/**
 * Resumen compacto de la Garantía ChefConnect (P-03) para quien está por pagar: pago retenido hasta después del servicio,
 * reembolso o sustituto si el aliado cancela, ventanas de reclamación y el plazo real de un reembolso de Mercado Pago. Todas
 * las cifras salen de las reglas vigentes (`GET /meta`), las mismas que aplica la API.
 */
export async function PaymentGuaranteeSummary({ rules }: { rules: BusinessRules }) {
  const t = await getTranslations('pages.guarantee.summary');
  const items: ReadonlyArray<{ icon: IconName; title: string; text: string }> = [
    {
      icon: 'coins',
      title: t('held.title'),
      text: t('held.text', { hours: rules.payoutDelayHours }),
    },
    { icon: 'refresh', title: t('allyCancels.title'), text: t('allyCancels.text') },
    {
      icon: 'alert',
      title: t('claims.title'),
      text: t('claims.text', {
        noncompliance: rules.claimWindowHours.noncompliance,
        health: rules.claimWindowHours.health,
        damage: rules.claimWindowHours.damage,
      }),
    },
    {
      icon: 'clock',
      title: t('refund.title'),
      text: t('refund.text', {
        min: rules.refundProcessingBusinessDays.min,
        max: rules.refundProcessingBusinessDays.max,
      }),
    },
  ];

  return (
    <section aria-labelledby="payment-guarantee-title" className={`${ui.card} mt-6`}>
      <p className={ui.eyebrow}>{t('label')}</p>
      <h2 id="payment-guarantee-title" className="mt-2 font-display text-xl font-semibold">
        {t('title')}
      </h2>
      <ul className="mt-5 grid gap-x-8 gap-y-5 sm:grid-cols-2">
        {items.map((item) => (
          <li key={item.title} className="flex gap-3">
            <LineIcon name={item.icon} className="mt-0.5 h-5 w-5 shrink-0 text-brand-700" />
            <div>
              <p className="text-sm font-semibold">{item.title}</p>
              <p className="mt-1 text-sm text-muted">{item.text}</p>
            </div>
          </li>
        ))}
      </ul>
      <Link href="/guarantee" className={`${ui.linkDraw} mt-6 min-h-11 text-sm text-brand-800`}>
        {t('more')}
      </Link>
    </section>
  );
}
