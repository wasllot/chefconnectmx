'use server';

import { notFound, redirect } from 'next/navigation';
import { getContainer } from '@/infrastructure/container';

/**
 * Simula el pago en la pasarela de desarrollo y entrega la notificación al mismo flujo que usa Mercado Pago real
 * (`POST /dev/checkout/{folio}/pay` de la API de Laravel).
 * Solo existe fuera de producción y sin credenciales de pago.
 */
export async function simulatePaymentAction(
  folio: string,
  outcome: 'approved' | 'rejected',
): Promise<void> {
  const { dev } = await getContainer();
  if (!dev) notFound();

  const checkout = await dev.getCheckout(folio);
  if (!checkout) notFound();

  await dev.simulatePayment(folio, outcome);

  const status = outcome === 'approved' ? 'success' : 'failure';
  redirect(`/${checkout.view.diner.locale}/bookings/${folio}?payment=${status}`);
}
