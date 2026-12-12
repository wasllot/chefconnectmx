import type {
  CancelBookingOutput,
  RegisterPayoutOutput,
  WebUseCases,
} from '@/application/use-cases';
import type { Result } from '@/domain/shared/result';
import type { AllyId, BookingId } from '@/domain/shared/types';
import { mapResult, type ApiClient, type ApiRequest, type HttpMethod } from './api-client';
import type { BookingFolioIndex } from './booking-refs';
import { reviveCancelOutput, reviveRegisterPayoutOutput, type Json } from './revive';

const enc = encodeURIComponent;
const done = (): undefined => undefined;

/** Resultado de las operaciones del panel que pueden despublicar el perfil. La API puede responder `null`. */
const unpublishedFlag = (data: { readonly unpublished?: boolean } | null) => ({
  unpublished: data?.unpublished === true,
});

/**
 * Casos de uso de la web sobre HTTP: cada `execute` llama al endpoint de docs/API.md y devuelve el mismo `Result` que
 * el caso de uso original. Quién actúa (`actor`, `dinerId`) lo toma la API del token, así que aquí se descarta.
 *
 * Los casos de uso que dispara un sistema externo (webhook de pago y tareas programadas) no existen aquí: los
 * ejecuta Laravel.
 */
export function createApiUseCases(client: ApiClient, folios: BookingFolioIndex): WebUseCases {
  const call = <T>(method: HttpMethod, path: string, request?: ApiRequest) =>
    client.request<T>(method, path, request);

  /**
   * Las rutas de reserva de la API usan el folio y los casos de uso reciben el `bookingId`: se traduce (ver
   * `BookingFolioIndex`). Si no se encuentra, es una reserva que la persona no ve: `not_found`.
   */
  async function onBooking<T>(
    bookingId: BookingId,
    action: (folio: string) => Promise<Result<T>>,
  ): Promise<Result<T>> {
    const folio = await folios.resolve(client, bookingId);
    return folio.ok ? action(enc(folio.value)) : folio;
  }

  return {
    // ---- Reservas ------------------------------------------------------------------------------
    submitBookingRequest: {
      execute: async ({ dinerId: _dinerId, ...body }) =>
        mapResult(
          await call<{ bookingId: string; folio: string }>('POST', '/bookings', { json: body }),
          (data) => ({ bookingId: data.bookingId as BookingId, folio: data.folio }),
        ),
    },
    acceptBookingRequest: {
      execute: ({ bookingId, allergiesConfirmed }) =>
        onBooking(bookingId, async (folio) =>
          mapResult(
            await call<null>('POST', `/bookings/${folio}/accept`, {
              json: { allergiesConfirmed: allergiesConfirmed === true },
            }),
            done,
          ),
        ),
    },
    rejectBookingRequest: {
      execute: ({ bookingId, reason }) =>
        onBooking(bookingId, async (folio) =>
          mapResult(
            await call<null>('POST', `/bookings/${folio}/reject`, {
              json: { reason: reason ?? null },
            }),
            done,
          ),
        ),
    },
    cancelBooking: {
      execute: ({ bookingId, reason, onBehalfOf }) =>
        onBooking(bookingId, async (folio) =>
          mapResult(
            await call<Json<CancelBookingOutput>>('POST', `/bookings/${folio}/cancel`, {
              json: { reason, ...(onBehalfOf ? { onBehalfOf } : {}) },
            }),
            reviveCancelOutput,
          ),
        ),
    },
    rescheduleBooking: {
      execute: ({ bookingId, newStartsAt }) =>
        onBooking(bookingId, async (folio) =>
          mapResult(
            await call<null>('POST', `/bookings/${folio}/reschedule`, { json: { newStartsAt } }),
            done,
          ),
        ),
    },
    submitReview: {
      execute: ({ bookingId, rating, comment }) =>
        onBooking(bookingId, async (folio) =>
          mapResult(
            await call<null>('POST', `/bookings/${folio}/review`, { json: { rating, comment } }),
            done,
          ),
        ),
    },
    openClaim: {
      execute: ({ bookingId, type, description, evidencePaths }) =>
        onBooking(bookingId, (folio) =>
          call<{ claimId: string }>('POST', `/bookings/${folio}/claims`, {
            json: { type, description, ...(evidencePaths ? { evidencePaths } : {}) },
          }),
        ),
    },

    // ---- Dinero y moderación (administración) --------------------------------------------------
    executeRefund: {
      execute: async ({ refundId }) =>
        mapResult(await call<null>('POST', `/admin/refunds/${enc(refundId)}/execute`), done),
    },
    createManualRefund: {
      execute: ({ actor: _actor, ...body }) =>
        call<{ refundId: string }>('POST', '/admin/refunds', { json: body }),
    },
    registerPayout: {
      execute: async ({ actor: _actor, ...body }) =>
        mapResult(
          await call<Json<RegisterPayoutOutput>>('POST', '/admin/payouts', { json: body }),
          reviveRegisterPayoutOutput,
        ),
    },
    resolveClaim: {
      execute: async ({ claimId, resolution }) =>
        mapResult(
          await call<null>('POST', `/admin/claims/${enc(claimId)}/resolve`, {
            json: { resolution },
          }),
          done,
        ),
    },
    moderateReview: {
      execute: async ({ reviewId, visible }) =>
        mapResult(
          await call<null>('POST', `/admin/reviews/${enc(reviewId)}/moderate`, {
            json: { visible },
          }),
          done,
        ),
    },
    reviewAllyApplication: {
      execute: async ({ allyId, decision, note }) =>
        mapResult(
          await call<null>('POST', `/admin/applications/${enc(allyId)}/review`, {
            json: { decision, note: note ?? null },
          }),
          done,
        ),
    },
    recordExternalContractingWarning: {
      execute: async ({ allyId, reason }) =>
        mapResult(
          await call<{ warnings?: number; removed: boolean }>(
            'POST',
            `/admin/allies/${enc(allyId)}/warnings`,
            { json: { reason } },
          ),
          (data) => ({ removed: data.removed }),
        ),
    },
    setAllyVisibility: {
      execute: ({ allyId, visible }) =>
        call<null>('POST', `/admin/allies/${enc(allyId)}/visibility`, { json: { visible } }),
    },

    // ---- Solicitud de alta de aliado (multipart) -----------------------------------------------
    submitAllyApplication: {
      execute: async ({ actor: _actor, files, ...fields }) =>
        mapResult(
          await call<{ allyId: string }>('POST', '/ally-applications', {
            // Un archivo por documento, con el nombre del tipo (`ine`, `proof_of_address`, `cv`…).
            multipart: { fields, files },
          }),
          (data) => ({ allyId: data.allyId as AllyId }),
        ),
    },

    // ---- Panel del aliado ----------------------------------------------------------------------
    updateAllyProfile: {
      execute: async ({ actor: _actor, ...body }) =>
        mapResult(
          await call<{ unpublished: boolean } | null>('PATCH', '/ally/profile', { json: body }),
          unpublishedFlag,
        ),
    },
    setPayoutAccount: {
      execute: async ({ clabe }) =>
        mapResult(await call<null>('PUT', '/ally/payout-account', { json: { clabe } }), done),
    },
    saveDish: {
      execute: ({ actor: _actor, ...body }) =>
        call<{ dishId: string }>('POST', '/ally/dishes', { json: body }),
    },
    archiveDish: {
      execute: async ({ dishId }) =>
        mapResult(
          await call<{ unpublished: boolean } | null>('DELETE', `/ally/dishes/${enc(dishId)}`),
          unpublishedFlag,
        ),
    },
    savePackage: {
      execute: ({ actor: _actor, ...body }) =>
        call<{ packageId: string }>('PUT', '/ally/packages', { json: body }),
    },
    archivePackage: {
      execute: async ({ packageId }) =>
        mapResult(
          await call<{ unpublished: boolean } | null>('DELETE', `/ally/packages/${enc(packageId)}`),
          unpublishedFlag,
        ),
    },
    saveAvailability: {
      execute: async ({ windows, blockedDates }) =>
        mapResult(
          await call<{ unpublished: boolean } | null>('PUT', '/ally/availability', {
            json: { windows, blockedDates },
          }),
          unpublishedFlag,
        ),
    },
    addGalleryPhoto: {
      execute: async ({ file }) =>
        mapResult(
          await call<{ path?: string } | null>('POST', '/ally/gallery', {
            multipart: { files: { file } },
          }),
          (data) => ({ path: data?.path ?? '' }),
        ),
    },
    removeGalleryPhoto: {
      execute: async ({ path }) =>
        mapResult(
          await call<{ unpublished: boolean } | null>('DELETE', '/ally/gallery', {
            json: { path },
          }),
          unpublishedFlag,
        ),
    },
    setAvatar: {
      execute: async ({ file }) =>
        mapResult(
          await call<{ path?: string } | null>('PUT', '/ally/avatar', {
            multipart: { files: { file } },
          }),
          (data) => ({ path: data?.path ?? '' }),
        ),
    },
    publishAllyProfile: {
      execute: async () => mapResult(await call<null>('POST', '/ally/publish'), done),
    },
    unpublishAllyProfile: {
      execute: async () => mapResult(await call<null>('POST', '/ally/unpublish'), done),
    },
  };
}
