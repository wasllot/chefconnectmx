import type { DevCheckout, DevOutboxMessage, DevTools } from '@/application/ports/dev-tools';
import type { DownloadProxy } from '@/application/ports/downloads';
import { pickLocalized } from '@/domain/shared/types';
import { unwrap, type ApiClient } from './api-client';
import { bookingViewFrom, type BookingFolioIndex } from './booking-refs';
import { reviveOutboxMessage, type BookingViewDto } from './revive';

const enc = encodeURIComponent;

/**
 * Herramientas de desarrollo sobre las rutas `/dev/*` de la API (solo existen con `APP_ENV=local`,
 * `PAYMENTS_DRIVER=simulated` y `DEV_TOOLS=true`; si no, responden 404 y la pantalla muestra "no encontrado").
 */
export class ApiDevTools implements DevTools {
  constructor(
    private readonly client: ApiClient,
    private readonly folios: BookingFolioIndex,
  ) {}

  async getCheckout(folio: string): Promise<DevCheckout | null> {
    const dto = await this.client.readOrNull<BookingViewDto>(`/dev/checkout/${enc(folio)}`);
    if (!dto) return null;
    const view = bookingViewFrom(this.folios, dto);
    return {
      view,
      title: pickLocalized(view.package.name, view.diner.locale),
      total: view.booking.props.total,
    };
  }

  async simulatePayment(folio: string, outcome: 'approved' | 'rejected'): Promise<void> {
    unwrap(
      await this.client.request('POST', `/dev/checkout/${enc(folio)}/pay`, { json: { outcome } }),
    );
  }

  async listOutbox(): Promise<readonly DevOutboxMessage[] | null> {
    const data =
      await this.client.readOrNull<Array<Parameters<typeof reviveOutboxMessage>[0]>>('/dev/outbox');
    if (!data) return null;
    // El más reciente primero.
    return data
      .map(reviveOutboxMessage)
      .sort((a, b) => b.createdAt.getTime() - a.createdAt.getTime());
  }
}

/** Descargas autenticadas del panel de administración: se piden a la API y se reenvían tal cual. */
export class ApiDownloadProxy implements DownloadProxy {
  constructor(private readonly client: ApiClient) {}

  adminDocument(id: string): Promise<Response> {
    return this.client.raw('GET', `/admin/documents/${enc(id)}`, { timeoutMs: 60_000 });
  }

  payoutsExport(kind: 'due' | 'paid'): Promise<Response> {
    return this.client.raw('GET', '/admin/payouts/export', { query: { kind }, timeoutMs: 60_000 });
  }
}
