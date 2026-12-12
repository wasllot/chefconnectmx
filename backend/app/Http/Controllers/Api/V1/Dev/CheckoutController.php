<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Dev;

use App\Application\UseCases\Bookings\ProcessPaymentWebhook;
use App\Application\UseCases\Bookings\WebhookOutcome;
use App\Http\Controllers\Api\V1\Bookings\BookingLocator;
use App\Http\Controllers\Controller;
use App\Http\Presenters\BookingPresenter;
use App\Http\Requests\Bookings\SimulatePaymentRequest;
use App\Http\Responses\ApiResponse;
use App\Infrastructure\Payments\SimulatedPaymentGateway;
use Illuminate\Http\JsonResponse;

/**
 * Pago simulado (solo desarrollo; el middleware `EnsureDevTools` responde 404 fuera de `APP_ENV=local` + `DEV_TOOLS=true` +
 * pasarela simulada). Lo usa la página anónima `/dev/checkout/<folio>` del front, a la que apunta el enlace de pago de
 * `SimulatedPaymentGateway`.
 */
final class CheckoutController extends Controller
{
    /** `GET /dev/checkout/{folio}`: la reserva a pagar (`BookingView`); `404` si no existe. */
    public function show(string $folio, BookingLocator $locator): JsonResponse
    {
        $view = $locator->find($folio);

        return $view === null ? BookingLocator::notFound() : ApiResponse::data(BookingPresenter::view($view));
    }

    /**
     * `POST /dev/checkout/{folio}/pay` `{ outcome: 'approved' | 'rejected' }`: registra el pago simulado por el total de la
     * reserva y entrega la notificación firmada al mismo `ProcessPaymentWebhook` que usa Mercado Pago real. Responde
     * `{ outcome, paymentId }` (`outcome` es el del webhook: `confirmed`, `ignored`, `flagged`…).
     */
    public function pay(
        string $folio,
        SimulatePaymentRequest $request,
        BookingLocator $locator,
        SimulatedPaymentGateway $gateway,
        ProcessPaymentWebhook $processPaymentWebhook,
    ): JsonResponse {
        $view = $locator->find($folio);
        if ($view === null) {
            return BookingLocator::notFound();
        }

        $props = $view->booking->props;
        $paymentId = $gateway->simulatePayment($props->folio, $props->total->cents, $request->status());

        return ApiResponse::result(
            $processPaymentWebhook->execute($gateway->signedWebhookFor($paymentId)),
            static fn (WebhookOutcome $outcome): array => ['outcome' => $outcome->value, 'paymentId' => $paymentId],
        );
    }
}
