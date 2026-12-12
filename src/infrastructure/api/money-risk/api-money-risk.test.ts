import { describe, expect, it } from 'vitest';
import { Money } from '@/domain/shared/money';
import type { BookingId } from '@/domain/shared/types';
import { errorBody, FakeApi, fakeToken, okData } from '../../../../tests/support/fake-api';
import { ApiClient, ApiError } from '../api-client';
import { ApiMoneyRisk } from './api-money-risk';

function riskFor(api: FakeApi) {
  return new ApiMoneyRisk(
    new ApiClient({
      baseUrl: 'http://api.test',
      tokenProvider: fakeToken('tok-1'),
      fetch: api.fetch,
    }),
  );
}

const claim = {
  id: 'c1',
  bookingId: 'b1',
  folio: 'CCMX-7K3Q9P2D',
  type: 'noncompliance',
  status: 'open',
  description: 'El chef llegó dos horas tarde.',
  openedByName: 'Valeria Moreno',
  allyId: 'a1',
  allyName: 'Mariana Ortega',
  createdAt: '2027-02-10T04:20:00.000Z',
  allyResponseDeadline: '2027-02-12T04:20:00.000Z',
  allyResponse: null,
  allyRespondedAt: null,
  evidence: [
    {
      id: 'e1',
      party: 'diner',
      fileName: 'cena.jpg',
      contentType: 'image/jpeg',
      sizeBytes: 2048,
      createdAt: '2027-02-10T04:20:00.000Z',
    },
  ],
  resolution: null,
  outcome: null,
  refundAmount: null,
  creditAmount: null,
  allyCharge: 0,
  refundId: null,
  resolvedAt: null,
  resolvedByName: null,
  paidTotal: 780000,
  allyPayout: 639600,
  refundable: 780000,
};

const dispute = {
  id: 'd1',
  bookingId: 'b1',
  folio: 'CCMX-7K3Q9P2D',
  allyId: 'a1',
  allyName: 'Mariana Ortega',
  dinerName: 'Valeria Moreno',
  provider: 'mercadopago',
  providerDisputeId: 'CB-1',
  providerPaymentId: 'MP-1',
  status: 'open',
  providerStatus: 'pending',
  amount: 780000,
  reason: null,
  openedAt: '2027-02-12T18:00:00.000Z',
  deadlineAt: '2027-02-22T18:00:00.000Z',
  submittedAt: null,
  resolvedAt: null,
  resolution: null,
  resolvedByName: null,
  allyPaid: false,
};

const jpeg = {
  fileName: 'cena.jpg',
  contentType: 'image/jpeg',
  data: new Uint8Array([0xff, 0xd8, 0xff, 0xe0]),
};

describe('ApiMoneyRisk · reclamaciones', () => {
  it('lista y reconstruye fechas, montos y evidencia', async () => {
    const api = new FakeApi().on('GET /claims', okData([claim]));
    const [detail] = await riskFor(api).listClaims({
      status: 'open',
      bookingId: 'b1' as BookingId,
    });

    expect(api.calls[0]!.query.get('status')).toBe('open');
    expect(api.calls[0]!.query.get('bookingId')).toBe('b1');
    expect(api.calls[0]!.headers.get('Authorization')).toBe('Bearer tok-1');
    expect(detail!.createdAt).toEqual(new Date('2027-02-10T04:20:00.000Z'));
    expect(detail!.allyResponseDeadline).toEqual(new Date('2027-02-12T04:20:00.000Z'));
    expect(detail!.refundable.cents).toBe(780000);
    expect(detail!.allyCharge.isZero()).toBe(true);
    expect(detail!.refundAmount).toBeNull();
    expect(detail!.evidence[0]!.createdAt).toBeInstanceOf(Date);
  });

  it('una reclamación que no se puede ver es null y un monto con decimales rompe el contrato', async () => {
    const api = new FakeApi()
      .on('GET /claims/x', errorBody(404, 'not_found'))
      .on('GET /claims/c1', okData({ ...claim, refundable: 7800.5 }));
    const risk = riskFor(api);

    await expect(risk.getClaim('x')).resolves.toBeNull();
    await expect(risk.getClaim('c1')).rejects.toBeInstanceOf(ApiError);
  });

  it('abre la reclamación en multipart con la evidencia como evidence[n] y el UUID de la reserva', async () => {
    const api = new FakeApi().on('POST /bookings/b1/claims', okData({ claimId: 'c9' }, 201));
    const result = await riskFor(api).openClaim({
      bookingId: 'b1' as BookingId,
      type: 'damage',
      description: 'Se rompió una copa de cristal.',
      files: [jpeg, { ...jpeg, fileName: 'ticket.pdf', contentType: 'application/pdf' }],
    });

    expect(result).toEqual({ ok: true, value: { claimId: 'c9' } });
    const form = api.calls[0]!.form!;
    expect(form.get('type')).toBe('damage');
    expect(form.get('description')).toBe('Se rompió una copa de cristal.');
    expect((form.get('evidence[0]') as File).name).toBe('cena.jpg');
    expect((form.get('evidence[1]') as File).name).toBe('ticket.pdf');
  });

  it('devuelve el error de negocio (archivo no válido, plazo cerrado)', async () => {
    const api = new FakeApi()
      .on(
        'POST /bookings/b1/claims',
        errorBody(422, 'upload_invalid', 'Demasiados', { maxFiles: 5 }),
      )
      .on('POST /claims/c1/response', errorBody(422, 'claim_response_closed'));
    const risk = riskFor(api);

    const opened = await risk.openClaim({
      bookingId: 'b1' as BookingId,
      type: 'damage',
      description: 'x',
      files: [],
    });
    expect(opened.ok ? null : opened.error.code).toBe('upload_invalid');
    expect(opened.ok ? null : opened.error.details).toEqual({ maxFiles: 5 });
    const answered = await risk.respondToClaim({
      claimId: 'c1',
      response: 'Mi versión',
      files: [jpeg],
    });
    expect(answered.ok ? null : answered.error.code).toBe('claim_response_closed');
    expect(api.callsTo('POST /claims/c1/response')[0]!.form!.get('response')).toBe('Mi versión');
  });

  it('resuelve con resultado tipificado y montos en centavos', async () => {
    const api = new FakeApi().on('POST /admin/claims/c1/resolve', okData(null));
    const result = await riskFor(api).resolveClaim({
      claimId: 'c1',
      resolution: 'Llegó tarde',
      outcome: 'partial_refund',
      amount: Money.pesos(1500),
      allyCharge: Money.pesos(1000),
    });

    expect(result.ok).toBe(true);
    expect(api.calls[0]!.json).toEqual({
      resolution: 'Llegó tarde',
      outcome: 'partial_refund',
      amount: 150000,
      allyCharge: 100000,
    });
  });

  it('descarga la evidencia cruda para reenviarla', async () => {
    const api = new FakeApi().on(
      'GET /claims/evidence/e1',
      new Response('bytes', { headers: { 'Content-Type': 'image/jpeg' } }),
    );
    const response = await riskFor(api).claimEvidence('e1');

    expect(response.headers.get('Content-Type')).toBe('image/jpeg');
    expect(await response.text()).toBe('bytes');
  });
});

describe('ApiMoneyRisk · contracargos', () => {
  it('lista con filtros y resumen', async () => {
    const api = new FakeApi().on(
      'GET /admin/disputes',
      okData({
        items: [dispute],
        total: 1,
        page: 1,
        perPage: 25,
        summary: { active: 1, overdue: 0, dueSoon: 1, activeAmount: 780000 },
      }),
    );
    const list = await riskFor(api).listDisputes({
      status: ['open', 'submitted'],
      due: 'soon',
      q: '',
    });

    expect(api.calls[0]!.query.get('status')).toBe('open,submitted');
    expect(api.calls[0]!.query.get('due')).toBe('soon');
    expect(api.calls[0]!.query.has('q')).toBe(false);
    expect(list.items[0]!.deadlineAt).toEqual(new Date('2027-02-22T18:00:00.000Z'));
    expect(list.items[0]!.amount.cents).toBe(780000);
    expect(list.summary.activeAmount.cents).toBe(780000);
  });

  it('cambia el estado y pide el paquete de evidencia crudo', async () => {
    const api = new FakeApi()
      .on('POST /admin/disputes/d1/status', okData(null))
      .on(
        'GET /admin/disputes/d1/evidence',
        new Response('<!doctype html>', { headers: { 'Content-Type': 'text/html' } }),
      )
      .on('GET /admin/disputes/d1', okData(dispute));
    const risk = riskFor(api);

    expect(
      (await risk.changeDisputeStatus({ disputeId: 'd1', status: 'won', note: 'Ganado' })).ok,
    ).toBe(true);
    expect(api.calls[0]!.json).toEqual({ status: 'won', note: 'Ganado' });
    expect(await (await risk.disputeEvidence('d1')).text()).toBe('<!doctype html>');
    expect((await risk.getDispute('d1'))?.openedAt).toEqual(new Date('2027-02-12T18:00:00.000Z'));
  });
});

describe('ApiMoneyRisk · CLABE y correos', () => {
  it('estado de pagos, retenidos, liberación y lista de bloqueo', async () => {
    const risk = {
      allyId: 'a1',
      allyName: 'Mariana Ortega',
      status: 'held',
      reason: 'clabe_change',
      heldUntil: '2027-01-13T18:00:00.000Z',
      holdId: 'h1',
      clabeLast4: '7899',
      changesInWindow: 1,
      lastChangeAt: '2027-01-10T18:00:00.000Z',
    };
    const api = new FakeApi()
      .on('GET /ally/payout-status', okData(risk))
      .on('GET /admin/payout-holds', okData([risk]))
      .on('POST /admin/payout-holds/h1/release', okData(null))
      .on(
        'GET /admin/clabe-blocklist',
        okData([
          {
            id: 'l1',
            bankCode: '012',
            last4: '7899',
            reason: 'Fraude',
            createdAt: '2027-01-10T18:00:00.000Z',
            createdByName: null,
          },
        ]),
      )
      .on('POST /admin/clabe-blocklist', errorBody(422, 'invalid_clabe'))
      .on('DELETE /admin/clabe-blocklist/l1', okData(null));
    const adapter = riskFor(api);

    expect((await adapter.payoutStatus())?.heldUntil).toEqual(new Date('2027-01-13T18:00:00.000Z'));
    expect(api.calls[0]!.query.has('allyId')).toBe(false);
    expect((await adapter.payoutHolds())[0]!.status).toBe('held');
    expect((await adapter.releaseHold('h1', 'Confirmado')).ok).toBe(true);
    expect(api.callsTo('POST /admin/payout-holds/h1/release')[0]!.json).toEqual({
      note: 'Confirmado',
    });
    expect((await adapter.blocklist())[0]!.createdAt).toBeInstanceOf(Date);
    const blocked = await adapter.blockClabe('123', 'Fraude');
    expect(blocked.ok ? null : blocked.error.code).toBe('invalid_clabe');
    expect((await adapter.unblockClabe('l1')).ok).toBe(true);
  });

  it('un panel sin perfil de aliado no tiene estado de pagos', async () => {
    const api = new FakeApi().on('GET /ally/payout-status', errorBody(404, 'not_found'));
    await expect(riskFor(api).payoutStatus()).resolves.toBeNull();
  });

  it('bandeja de correos: lista, detalle y reenvío', async () => {
    const row = {
      id: 7,
      kind: 'booking.paymentConfirmed',
      to: 'valeria@example.test',
      subject: 'Reserva confirmada',
      status: 'failed',
      attempts: 5,
      lastError: 'Connection refused',
      nextAttemptAt: null,
      sentAt: null,
      createdAt: '2027-01-10T18:00:00.000Z',
    };
    const api = new FakeApi()
      .on(
        'GET /admin/emails',
        okData({
          items: [row],
          total: 1,
          page: 1,
          perPage: 25,
          kinds: ['booking.paymentConfirmed'],
          counts: { pending: 0, sent: 3, failed: 1 },
        }),
      )
      .on('GET /admin/emails/7', okData({ ...row, text: 'texto', html: '<p>html</p>' }))
      .on('POST /admin/emails/7/resend', errorBody(422, 'invalid_transition'));
    const adapter = riskFor(api);

    const list = await adapter.listEmails({
      status: ['failed'],
      kind: 'booking.paymentConfirmed',
      page: 2,
    });
    expect(api.calls[0]!.query.get('status')).toBe('failed');
    expect(api.calls[0]!.query.get('page')).toBe('2');
    expect(list.counts).toEqual({ pending: 0, sent: 3, failed: 1 });
    expect(list.items[0]!.createdAt).toBeInstanceOf(Date);
    expect((await adapter.getEmail(7))?.html).toBe('<p>html</p>');
    const resent = await adapter.resendEmail(7);
    expect(resent.ok ? null : resent.error.code).toBe('invalid_transition');
  });

  it('herramientas de desarrollo: fuera de desarrollo la bandeja no existe', async () => {
    const api = new FakeApi()
      .on('GET /dev/mail/outage', errorBody(404, 'not_found'))
      .on('PUT /dev/mail/outage', okData({ down: true }))
      .on(
        'POST /dev/checkout/CCMX-1/chargeback',
        okData({ outcome: 'opened', chargebackId: 'SIM-CB-1' }),
      );
    const adapter = riskFor(api);

    await expect(adapter.mailOutage()).resolves.toBeNull();
    expect((await adapter.setMailOutage(true)).ok).toBe(true);
    expect(await adapter.simulateChargeback('CCMX-1')).toEqual({
      ok: true,
      value: { outcome: 'opened' },
    });
  });
});
