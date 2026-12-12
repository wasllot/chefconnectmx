<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Risk;

use App\Application\ReadModels\Risk\BlocklistEntryView;
use App\Application\ReadModels\Risk\PayoutRiskView;
use App\Application\UseCases\PayoutRisk\GetPayoutRisk;
use App\Application\UseCases\PayoutRisk\ManageClabeBlocklist;
use App\Application\UseCases\PayoutRisk\ReleasePayoutHold;
use App\Application\UseCases\PayoutRisk\ReleasePayoutHoldInput;
use App\Http\Controllers\Api\V1\Admin\AdminController;
use App\Http\Presenters\RiskPresenter;
use App\Http\Requests\Risk\BlocklistRequest;
use App\Http\Requests\Risk\NoteRequest;
use App\Http\Responses\ApiResponse;
use App\Http\Support\ActorResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Antifraude de la CLABE (M-06): el estado de pagos del aliado (`GET /ally/payout-status`, el administrador con `?allyId=`), los
 * aliados retenidos o bloqueados (`GET /admin/payout-holds`) con su liberación tras revisión, y la lista de bloqueo de CLABEs.
 */
final class PayoutRiskController extends AdminController
{
    protected static function readActions(): array
    {
        return ['holds', 'blocklist'];
    }

    public function allyStatus(Request $request, GetPayoutRisk $risk): JsonResponse
    {
        $allyId = $request->query('allyId');

        return ApiResponse::result(
            $risk->forAlly(ActorResolver::from($request), is_string($allyId) && $allyId !== '' ? strtolower($allyId) : null),
            RiskPresenter::payoutRisk(...),
        );
    }

    public function holds(Request $request, GetPayoutRisk $risk): JsonResponse
    {
        return ApiResponse::result(
            $risk->flagged(ActorResolver::from($request)),
            static fn (array $views): array => array_map(static fn (PayoutRiskView $view): array => RiskPresenter::payoutRisk($view), $views),
        );
    }

    public function release(NoteRequest $request, ReleasePayoutHold $release, string $holdId): JsonResponse
    {
        return ApiResponse::result($release->execute(new ReleasePayoutHoldInput($holdId, ActorResolver::from($request), $request->note())));
    }

    public function blocklist(Request $request, ManageClabeBlocklist $blocklist): JsonResponse
    {
        return ApiResponse::result(
            $blocklist->list(ActorResolver::from($request)),
            static fn (array $entries): array => array_map(static fn (BlocklistEntryView $entry): array => RiskPresenter::blocklistEntry($entry), $entries),
        );
    }

    public function block(BlocklistRequest $request, ManageClabeBlocklist $blocklist): JsonResponse
    {
        return ApiResponse::result(
            $blocklist->add(ActorResolver::from($request), $request->clabe(), $request->reason()),
            static fn (string $id): array => ['id' => $id],
            Response::HTTP_CREATED,
        );
    }

    public function unblock(Request $request, ManageClabeBlocklist $blocklist, string $id): JsonResponse
    {
        return ApiResponse::result($blocklist->remove(ActorResolver::from($request), $id));
    }
}
