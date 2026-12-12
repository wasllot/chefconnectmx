import { getTranslations } from 'next-intl/server';
import { notFound } from 'next/navigation';
import { ui } from '@/components/ui';
import { getContainer } from '@/infrastructure/container';
import { simulatePaymentAction } from '@/web/actions/dev';

export const dynamic = 'force-dynamic';

type Props = { params: Promise<{ folio: string }> };

/** "Mercado Pago" simulado: lo sirve la API de Laravel (`/dev/*`), que solo lo expone fuera de producción. */
export default async function DevCheckoutPage({ params }: Props) {
  const { dev } = await getContainer();
  if (!dev) notFound();

  const { folio } = await params;
  const checkout = await dev.getCheckout(folio);
  if (!checkout) notFound();
  const { view } = checkout;

  const t = await getTranslations({ locale: view.diner.locale, namespace: 'dev' });

  return (
    <div className={`${ui.card} space-y-5`}>
      <h1 className="text-2xl font-bold">{t('checkoutTitle')}</h1>
      <p className="text-sm text-muted">{t('checkoutText')}</p>
      <dl className="space-y-1 text-sm">
        <div className="flex justify-between">
          <dt className="text-muted">Folio</dt>
          <dd className="font-mono">{folio}</dd>
        </div>
        <div className="flex justify-between">
          <dt className="text-muted">{checkout.title}</dt>
          <dd className="text-lg font-bold">{checkout.total.format(view.diner.locale)}</dd>
        </div>
      </dl>
      <div className="flex flex-wrap gap-3">
        <form action={simulatePaymentAction.bind(null, folio, 'approved')}>
          <button type="submit" className={ui.buttonPrimary}>
            {t('approve')}
          </button>
        </form>
        <form action={simulatePaymentAction.bind(null, folio, 'rejected')}>
          <button type="submit" className={ui.buttonSecondary}>
            {t('reject')}
          </button>
        </form>
      </div>
    </div>
  );
}
