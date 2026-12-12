<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\Bookings\AdminBookingsController;
use App\Http\Controllers\Api\V1\Bookings\AllyAvailabilityController;
use App\Http\Controllers\Api\V1\Bookings\BookingChangeController;
use App\Http\Controllers\Api\V1\Bookings\BookingCheckInController;
use App\Http\Controllers\Api\V1\Bookings\BookingResponseController;
use App\Http\Controllers\Api\V1\Bookings\BookingsController;
use App\Http\Controllers\Api\V1\Bookings\MessageTemplatesController;
use App\Http\Controllers\Api\V1\Bookings\PaymentWebhookController;
use Illuminate\Support\Facades\Route;

/*
 * Rutas de: Reservas, pagos y webhook.
 * Este archivo lo incluye routes/api.php dentro del prefijo /api/v1 y con el middleware `api`.
 *
 * `{folio}` acepta el folio (`CCMX-…`) o el UUID de la reserva (acuerdo 1 de docs/API.md). La autorización fina (de quién es la
 * reserva, en qué estado está) la decide cada caso de uso y la API responde con su ErrorCode.
 */
Route::middleware('auth:sanctum')->group(function (): void {
    Route::post('bookings', [BookingsController::class, 'store']);
    Route::get('bookings', [BookingsController::class, 'index']);
    Route::get('bookings/{folio}', [BookingsController::class, 'show']);
    Route::post('bookings/{folio}/accept', [BookingResponseController::class, 'accept']);
    Route::post('bookings/{folio}/reject', [BookingResponseController::class, 'reject']);
    Route::post('bookings/{folio}/cancel', [BookingChangeController::class, 'cancel']);
    Route::post('bookings/{folio}/reschedule', [BookingChangeController::class, 'reschedule']);

    // Operación de reservas (F5, docs/API-F5-OPERACION.md): check-in del aliado y plantillas de mensaje.
    Route::post('bookings/{folio}/check-in', BookingCheckInController::class);
    Route::get('ally/message-templates', [MessageTemplatesController::class, 'index']);
    Route::post('ally/message-templates', [MessageTemplatesController::class, 'store']);
    Route::put('ally/message-templates/{id}', [MessageTemplatesController::class, 'update'])->whereUuid('id');
    Route::delete('ally/message-templates/{id}', [MessageTemplatesController::class, 'destroy'])->whereUuid('id');

    // Administración de reservas y reembolsos (la autorización la hacen el controlador/caso de uso: solo administrador).
    Route::get('admin/bookings', [AdminBookingsController::class, 'index']);
    Route::post('admin/refunds/{id}/execute', [AdminBookingsController::class, 'executeRefund']);
});

// Disponibilidad pública de un aliado para el formulario de reserva (F5): sin sesión e informativa.
Route::get('allies/{allyId}/availability', AllyAvailabilityController::class)->whereUuid('allyId');

// Webhook de Mercado Pago: sin sesión (lo autentica la firma) y sin límite de uso (la pasarela reintenta en ráfagas).
Route::post('webhooks/mercadopago', PaymentWebhookController::class)->withoutMiddleware('throttle:api');
Route::get('webhooks/mercadopago', [PaymentWebhookController::class, 'ping'])->withoutMiddleware('throttle:api');
