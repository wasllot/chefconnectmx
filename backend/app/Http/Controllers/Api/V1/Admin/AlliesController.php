<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Application\ReadModels\AdminReader;
use App\Application\UseCases\Moderation\RecordedWarning;
use App\Application\UseCases\Moderation\RecordExternalContractingWarning;
use App\Application\UseCases\Moderation\SetAllyVisibility;
use App\Application\UseCases\Moderation\SetAllyVisibilityInput;
use App\Http\Presenters\AdminPresenter;
use App\Http\Requests\Admin\RecordWarningRequest;
use App\Http\Requests\Admin\VisibilityRequest;
use App\Http\Responses\ApiResponse;
use App\Http\Support\ActorResolver;
use Illuminate\Http\JsonResponse;

/**
 * Aliados desde el panel: `GET /admin/allies`, avisos por contratación externa (`POST /admin/allies/{allyId}/warnings`) y
 * ocultar/mostrar el perfil (`POST /admin/allies/{allyId}/visibility`).
 */
final class AlliesController extends AdminController
{
    protected static function readActions(): array
    {
        return ['index'];
    }

    public function index(AdminReader $admin): JsonResponse
    {
        return ApiResponse::data(AdminPresenter::list($admin->listAllies(), AdminPresenter::ally(...)));
    }

    /** Devuelve `{ warnings, removed }` (acuerdo 4: al menos `removed`). */
    public function warn(RecordWarningRequest $request, RecordExternalContractingWarning $warn, string $allyId): JsonResponse
    {
        return ApiResponse::result(
            $warn->execute($request->toInput(ActorResolver::from($request), $allyId)),
            static fn (RecordedWarning $warning): array => AdminPresenter::recordedWarning($warning),
        );
    }

    public function visibility(VisibilityRequest $request, SetAllyVisibility $setVisibility, string $allyId): JsonResponse
    {
        return ApiResponse::result(
            $setVisibility->execute(new SetAllyVisibilityInput($allyId, $request->visible(), ActorResolver::from($request))),
            static fn (): null => null,
        );
    }
}
