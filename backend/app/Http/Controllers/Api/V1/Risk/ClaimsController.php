<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Risk;

use App\Application\ReadModels\Risk\ClaimDetail;
use App\Application\UseCases\Claims\ClaimEvidenceDownload;
use App\Application\UseCases\Claims\GetClaim;
use App\Application\UseCases\Claims\GetClaimEvidence;
use App\Application\UseCases\Claims\ListClaims;
use App\Application\UseCases\Claims\RespondToClaim;
use App\Http\Controllers\Controller;
use App\Http\Presenters\RiskPresenter;
use App\Http\Requests\Risk\ListRiskClaimsRequest;
use App\Http\Requests\Risk\RespondToClaimRequest;
use App\Http\Responses\ApiResponse;
use App\Http\Support\ActorResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * Reclamaciones completas (M-03) para las tres partes: el comensal ve las suyas, el aliado las de sus reservas y el administrador
 * todas (`GET /claims`, `GET /claims/{id}`); el aliado responde (`POST /claims/{id}/response`) y cualquiera de ellos descarga la
 * evidencia (`GET /claims/evidence/{id}`). A quien no es parte, la reclamación "no existe" (404).
 */
final class ClaimsController extends Controller
{
    public function index(ListRiskClaimsRequest $request, ListClaims $list): JsonResponse
    {
        return ApiResponse::result(
            $list->execute(ActorResolver::from($request), $request->status(), $request->bookingId()),
            static fn (array $claims): array => array_map(static fn (ClaimDetail $claim): array => RiskPresenter::claim($claim), $claims),
        );
    }

    public function show(Request $request, GetClaim $get, string $id): JsonResponse
    {
        return ApiResponse::result($get->execute(ActorResolver::from($request), $id), RiskPresenter::claim(...));
    }

    public function respond(RespondToClaimRequest $request, RespondToClaim $respond, string $id): JsonResponse
    {
        if ($request->hasInvalidUpload()) {
            return ApiResponse::error('upload_invalid', 'Un archivo de evidencia no llegó completo', [], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return ApiResponse::result($respond->execute($request->toInput(ActorResolver::from($request), $id)));
    }

    /** El archivo (binario) con su tipo real y su nombre, aunque el cliente pida JSON; `404` si no existe o no es parte. */
    public function evidence(Request $request, GetClaimEvidence $get, string $id): Response
    {
        $result = $get->execute(ActorResolver::from($request), $id);
        if ($result->isErr()) {
            return ApiResponse::domainError($result->error());
        }
        /** @var ClaimEvidenceDownload $file */
        $file = $result->value();
        $ascii = (string) preg_replace('/[^\x20-\x7E]|[%"\\\\\/]/', '_', $file->fileName);

        return new HttpResponse($file->data, Response::HTTP_OK, [
            'Content-Type' => $file->contentType,
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_INLINE, str_replace(['/', '\\'], '_', $file->fileName), $ascii === '' ? 'evidencia' : $ascii),
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
