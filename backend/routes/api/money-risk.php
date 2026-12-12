<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\Risk\ClaimsController;
use App\Http\Controllers\Api\V1\Risk\DisputesController;
use App\Http\Controllers\Api\V1\Risk\EmailsController;
use App\Http\Controllers\Api\V1\Risk\PayoutRiskController;
use Illuminate\Support\Facades\Route;

/*
 * Rutas de: Dinero y riesgo (F5) — reclamaciones con evidencia (M-03), contracargos (M-04), antifraude de CLABE (M-06) y bandeja
 * de salida de correos (M-07). Contrato en docs/API-F5-DINERO.md. Las incluye routes/api.php dentro de /api/v1.
 *
 * Todas exigen sesión. En /admin/* las lecturas exigen el rol de administrador en el controlador y las escrituras las autoriza el
 * caso de uso. Abrir una reclamación (`POST /bookings/{folio}/claims`) y resolverla (`POST /admin/claims/{id}/resolve`) siguen en
 * routes/api/back-office.php; el aviso de contracargo llega por el webhook de pagos (`POST /webhooks/mercadopago`).
 */
Route::middleware('auth:sanctum')->group(function (): void {
    Route::get('claims', [ClaimsController::class, 'index']);
    Route::get('claims/evidence/{id}', [ClaimsController::class, 'evidence'])->whereUuid('id');
    Route::get('claims/{id}', [ClaimsController::class, 'show'])->whereUuid('id');
    Route::post('claims/{id}/response', [ClaimsController::class, 'respond'])->whereUuid('id');

    Route::get('ally/payout-status', [PayoutRiskController::class, 'allyStatus']);

    Route::prefix('admin')->group(function (): void {
        Route::get('disputes', [DisputesController::class, 'index']);
        Route::get('disputes/{id}', [DisputesController::class, 'show'])->whereUuid('id');
        Route::get('disputes/{id}/evidence', [DisputesController::class, 'evidence'])->whereUuid('id');
        Route::post('disputes/{id}/status', [DisputesController::class, 'status'])->whereUuid('id');

        Route::get('payout-holds', [PayoutRiskController::class, 'holds']);
        Route::post('payout-holds/{holdId}/release', [PayoutRiskController::class, 'release'])->whereUuid('holdId');
        Route::get('clabe-blocklist', [PayoutRiskController::class, 'blocklist']);
        Route::post('clabe-blocklist', [PayoutRiskController::class, 'block']);
        Route::delete('clabe-blocklist/{id}', [PayoutRiskController::class, 'unblock'])->whereUuid('id');

        Route::get('emails', [EmailsController::class, 'index']);
        Route::get('emails/{id}', [EmailsController::class, 'show'])->whereNumber('id');
        Route::post('emails/{id}/resend', [EmailsController::class, 'resend'])->whereNumber('id');
    });
});
