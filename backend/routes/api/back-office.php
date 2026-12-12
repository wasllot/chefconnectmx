<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\Admin\AlliesController;
use App\Http\Controllers\Api\V1\Admin\ApplicationsController;
use App\Http\Controllers\Api\V1\Admin\ClaimsController;
use App\Http\Controllers\Api\V1\Admin\DashboardController;
use App\Http\Controllers\Api\V1\Admin\DocumentsController;
use App\Http\Controllers\Api\V1\Admin\PaymentsController;
use App\Http\Controllers\Api\V1\Admin\PayoutsController;
use App\Http\Controllers\Api\V1\Admin\RefundsController;
use App\Http\Controllers\Api\V1\Admin\ReviewsController;
use App\Http\Controllers\Api\V1\Applications\AllyApplicationController;
use App\Http\Controllers\Api\V1\Postsale\BookingClaimController;
use App\Http\Controllers\Api\V1\Postsale\BookingReviewController;
use Illuminate\Support\Facades\Route;

/*
 * Rutas de: Administración y postventa.
 * Este archivo lo incluye routes/api.php dentro del prefijo /api/v1 y con el middleware `api`.
 *
 * Todas exigen sesión (`auth:sanctum`). En /admin/* las lecturas exigen el rol de administrador en el controlador y las escrituras
 * las autoriza el caso de uso. `GET /admin/bookings` y `POST /admin/refunds/{id}/execute` son del área de reservas y pagos.
 */
Route::middleware('auth:sanctum')->group(function (): void {
    // Postventa del comensal: `{folio}` es el folio o el UUID de la reserva (acuerdo 1).
    Route::post('bookings/{folio}/review', BookingReviewController::class);
    Route::post('bookings/{folio}/claims', BookingClaimController::class);

    // Solicitud de alta de aliado (multipart): cualquier persona con sesión.
    Route::post('ally-applications', AllyApplicationController::class);

    Route::prefix('admin')->group(function (): void {
        Route::get('counts', [DashboardController::class, 'counts']);

        Route::get('applications', [ApplicationsController::class, 'index']);
        Route::post('applications/{allyId}/review', [ApplicationsController::class, 'review']);

        Route::get('allies', [AlliesController::class, 'index']);
        Route::post('allies/{allyId}/warnings', [AlliesController::class, 'warn']);
        Route::post('allies/{allyId}/visibility', [AlliesController::class, 'visibility']);

        Route::get('refunds/pending', [RefundsController::class, 'pending']);
        Route::post('refunds', [RefundsController::class, 'store']);

        Route::get('payments/anomalies', [PaymentsController::class, 'anomalies']);

        Route::get('claims', [ClaimsController::class, 'index']);
        Route::post('claims/{id}/resolve', [ClaimsController::class, 'resolve']);

        Route::get('payouts/due', [PayoutsController::class, 'due']);
        Route::get('payouts/export', [PayoutsController::class, 'export']);
        Route::get('payouts', [PayoutsController::class, 'index']);
        Route::post('payouts', [PayoutsController::class, 'store']);

        Route::get('reviews', [ReviewsController::class, 'index']);
        Route::post('reviews/{id}/moderate', [ReviewsController::class, 'moderate']);

        Route::get('documents/{id}', [DocumentsController::class, 'show']);
    });
});
