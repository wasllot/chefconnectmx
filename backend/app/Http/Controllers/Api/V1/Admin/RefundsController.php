<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Application\ReadModels\AdminReader;
use App\Application\UseCases\Money\CreateManualRefund;
use App\Http\Presenters\AdminPresenter;
use App\Http\Requests\Admin\CreateManualRefundRequest;
use App\Http\Responses\ApiResponse;
use App\Http\Support\ActorResolver;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Reembolsos: `GET /admin/refunds/pending` y el reembolso manual `POST /admin/refunds` (`201 { refundId }`). La ejecución en la
 * pasarela (`POST /admin/refunds/{id}/execute`) es del área de reservas y pagos.
 */
final class RefundsController extends AdminController
{
    protected static function readActions(): array
    {
        return ['pending'];
    }

    public function pending(AdminReader $admin): JsonResponse
    {
        return ApiResponse::data(AdminPresenter::list($admin->listPendingRefunds(), AdminPresenter::refund(...)));
    }

    public function store(CreateManualRefundRequest $request, CreateManualRefund $createRefund): JsonResponse
    {
        return ApiResponse::result(
            $createRefund->execute($request->toInput(ActorResolver::from($request))),
            static fn (string $refundId): array => ['refundId' => $refundId],
            Response::HTTP_CREATED,
        );
    }
}
