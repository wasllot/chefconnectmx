<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Risk;

use App\Application\Ports\Clock;
use App\Application\ReadModels\Risk\DisputeEvidence;
use App\Application\UseCases\Disputes\ChangeDisputeStatus;
use App\Application\UseCases\Disputes\GetDispute;
use App\Application\UseCases\Disputes\ListDisputes;
use App\Http\Controllers\Api\V1\Admin\AdminController;
use App\Http\Presenters\DisputeEvidenceHtml;
use App\Http\Presenters\RiskPresenter;
use App\Http\Requests\Risk\ChangeDisputeStatusRequest;
use App\Http\Requests\Risk\ListDisputesRequest;
use App\Http\Responses\ApiResponse;
use App\Http\Support\ActorResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * Contracargos (M-04), solo el administrador: la tabla con cuenta regresiva y filtros (`GET /admin/disputes`), el detalle, el paquete
 * de evidencia en HTML imprimible (`GET /admin/disputes/{id}/evidence`) y el avance (`POST /admin/disputes/{id}/status`).
 */
final class DisputesController extends AdminController
{
    protected static function readActions(): array
    {
        return ['index', 'show', 'evidence'];
    }

    public function index(ListDisputesRequest $request, ListDisputes $list): JsonResponse
    {
        return ApiResponse::result(
            $list->execute(ActorResolver::from($request), $request->filters(), $request->pageRequest()),
            RiskPresenter::disputeList(...),
        );
    }

    public function show(Request $request, GetDispute $get, string $id): JsonResponse
    {
        return ApiResponse::result($get->execute(ActorResolver::from($request), $id), RiskPresenter::dispute(...));
    }

    /** HTML imprimible (`text/html`, descarga `evidencia-<folio>.html`); cada descarga queda en el registro. */
    public function evidence(Request $request, GetDispute $get, Clock $clock, LoggerInterface $logger, string $id): Response
    {
        $actor = ActorResolver::from($request);
        $result = $get->evidence($actor, $id);
        if ($result->isErr()) {
            return ApiResponse::domainError($result->error());
        }
        /** @var DisputeEvidence $evidence */
        $evidence = $result->value();
        $logger->info('Paquete de evidencia de contracargo descargado', ['disputeId' => $id, 'adminId' => $actor->userId]);
        $name = 'evidencia-'.preg_replace('/[^A-Za-z0-9_-]/', '_', $evidence->dispute->folio ?? $evidence->dispute->providerDisputeId).'.html';

        return new HttpResponse(DisputeEvidenceHtml::render($evidence, $clock->now()), Response::HTTP_OK, [
            'Content-Type' => 'text/html; charset=utf-8',
            'Content-Disposition' => "attachment; filename=\"{$name}\"",
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function status(ChangeDisputeStatusRequest $request, ChangeDisputeStatus $change, string $id): JsonResponse
    {
        return ApiResponse::result($change->execute($request->toInput(ActorResolver::from($request), $id)));
    }
}
