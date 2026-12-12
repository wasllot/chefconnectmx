<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Panels;

use App\Application\UseCases\Panels\Admin\ChangeUserRole;
use App\Application\UseCases\Panels\Admin\ChangeUserRoleInput;
use App\Application\UseCases\Panels\Admin\RoleChange;
use App\Http\Controllers\Controller;
use App\Http\Presenters\Panels\AdminPanelPresenter;
use App\Http\Requests\Panels\ChangeRoleRequest;
use App\Http\Responses\ApiResponse;
use App\Http\Support\ActorResolver;
use Illuminate\Http\JsonResponse;

/** `PUT /panel/admin/users/{id}/role`: cambio de rol con bitácora (el listado es la tabla `users`). */
final class AdminUsersController extends Controller
{
    public function role(ChangeRoleRequest $request, ChangeUserRole $change, string $id): JsonResponse
    {
        return ApiResponse::result(
            $change->execute(new ChangeUserRoleInput(ActorResolver::from($request), strtolower($id), $request->role())),
            static fn (RoleChange $value): array => AdminPanelPresenter::roleChange($value),
        );
    }
}
