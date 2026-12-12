<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Studio;

use App\Application\UseCases\Studio\PublishAllyProfile;
use App\Application\UseCases\Studio\PublishAllyProfileInput;
use App\Application\UseCases\Studio\SetPayoutAccount;
use App\Application\UseCases\Studio\UnpublishAllyProfile;
use App\Application\UseCases\Studio\UnpublishAllyProfileInput;
use App\Application\UseCases\Studio\UpdateAllyProfile;
use App\Http\Controllers\Controller;
use App\Http\Presenters\StudioPresenter;
use App\Http\Requests\Studio\PayoutAccountRequest;
use App\Http\Requests\Studio\UpdateProfileRequest;
use App\Http\Responses\ApiResponse;
use App\Http\Support\ActorResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Perfil del aliado: datos públicos, CLABE y publicación (`PATCH /ally/profile`, `PUT /ally/payout-account`, `POST /ally/{publish,unpublish}`). */
final class ProfileController extends Controller
{
    /** `{ unpublished }`: si el cambio dejó incompleto un perfil publicado, se despublicó. */
    public function update(UpdateProfileRequest $request, UpdateAllyProfile $updateProfile): JsonResponse
    {
        $result = $updateProfile->execute($request->toInput());

        return $result->isErr()
            ? ApiResponse::domainError($result->error())
            : ApiResponse::data(StudioPresenter::change($result->value()));
    }

    public function payoutAccount(PayoutAccountRequest $request, SetPayoutAccount $setPayoutAccount): JsonResponse
    {
        return ApiResponse::result($setPayoutAccount->execute($request->toInput()));
    }

    /** `publish_blocked` con `details: { issues, invalidPackages }` si falta algo de la lista de verificación. */
    public function publish(Request $request, PublishAllyProfile $publish): JsonResponse
    {
        return ApiResponse::result($publish->execute(new PublishAllyProfileInput(ActorResolver::from($request))));
    }

    public function unpublish(Request $request, UnpublishAllyProfile $unpublish): JsonResponse
    {
        return ApiResponse::result($unpublish->execute(new UnpublishAllyProfileInput(ActorResolver::from($request))));
    }
}
