<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Application\ReadModels\AdminReader;
use App\Http\Presenters\AdminPresenter;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;

/** `GET /admin/payments/anomalies`: pagos que no cuadran y esperan revisión manual. */
final class PaymentsController extends AdminController
{
    protected static function readActions(): array
    {
        return ['anomalies'];
    }

    public function anomalies(AdminReader $admin): JsonResponse
    {
        return ApiResponse::data(AdminPresenter::list($admin->listPaymentAnomalies(), AdminPresenter::paymentAnomaly(...)));
    }
}
