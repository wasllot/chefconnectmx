<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Dev;

use App\Application\UseCases\Disputes\ChargebackOutcome;
use App\Application\UseCases\Disputes\ProcessChargebackWebhook;
use App\Http\Controllers\Controller;
use App\Http\Requests\Risk\SimulateChargebackRequest;
use App\Http\Responses\ApiResponse;
use App\Infrastructure\Mail\DevMailOutage;
use App\Infrastructure\Payments\SimulatedChargebackGateway;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Herramientas de desarrollo de dinero y riesgo (el middleware `EnsureDevTools` responde 404 fuera de `APP_ENV=local` +
 * `DEV_TOOLS=true` + pasarela simulada):
 *
 * - `POST /dev/checkout/{folio}/chargeback` `{ amount?, reason? }`: contracargo simulado sobre el pago aprobado de la reserva,
 *   entregado firmado al mismo `ProcessChargebackWebhook` que usa Mercado Pago real. `{ outcome, chargebackId }`.
 * - `GET|PUT /dev/mail/outage` `{ down }`: simula el servidor de correo caído, para ver correos fallar y reenviarlos.
 */
final class RiskDevController extends Controller
{
    public function chargeback(
        string $folio,
        SimulateChargebackRequest $request,
        SimulatedChargebackGateway $gateway,
        ProcessChargebackWebhook $process,
    ): JsonResponse {
        $chargebackId = $gateway->simulateForFolio($folio, $request->amount(), $request->reason());
        if ($chargebackId === null) {
            return ApiResponse::error('not_found', 'La reserva no existe o no tiene un pago aprobado', [], Response::HTTP_NOT_FOUND);
        }

        return ApiResponse::result(
            $process->execute($gateway->signedWebhookFor($chargebackId)),
            static fn (ChargebackOutcome $outcome): array => ['outcome' => $outcome->value, 'chargebackId' => $chargebackId],
        );
    }

    public function outage(DevMailOutage $outage): JsonResponse
    {
        return ApiResponse::data(['down' => $outage->active()]);
    }

    public function setOutage(Request $request, DevMailOutage $outage): JsonResponse
    {
        $request->validate(['down' => ['required', 'boolean']]);
        $outage->set($request->boolean('down'));

        return ApiResponse::data(['down' => $outage->active()]);
    }
}
