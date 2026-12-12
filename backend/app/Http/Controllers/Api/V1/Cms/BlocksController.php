<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Cms;

use App\Application\Ports\Cms\CmsQueries;
use App\Application\UseCases\Cms\CmsActionInput;
use App\Application\UseCases\Cms\DeleteBlock;
use App\Application\UseCases\Cms\SaveBlock;
use App\Domain\Cms\CmsBlock;
use App\Domain\Shared\ErrorCode;
use App\Http\Controllers\Controller;
use App\Http\Presenters\Cms\CmsPresenter;
use App\Http\Presenters\Cms\CmsResponse;
use App\Http\Requests\Cms\SaveBlockRequest;
use App\Http\Responses\ApiResponse;
use App\Http\Support\ActorResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Bloques reutilizables (`/admin/cms/blocks`): CRUD; borrar uno en uso da `409 block_in_use`. */
final class BlocksController extends Controller
{
    public function index(CmsQueries $queries): JsonResponse
    {
        return ApiResponse::data(array_map(CmsPresenter::block(...), $queries->blocks()));
    }

    public function store(SaveBlockRequest $request, SaveBlock $saveBlock): JsonResponse
    {
        return CmsResponse::result($saveBlock->execute($request->toInput(null)), static fn (CmsBlock $b): array => CmsPresenter::block($b), 201);
    }

    public function show(CmsQueries $queries, string $id): JsonResponse
    {
        $block = $queries->block($id);

        return $block === null ? ApiResponse::failure(ErrorCode::NotFound, 'El bloque no existe') : ApiResponse::data(CmsPresenter::block($block));
    }

    public function update(SaveBlockRequest $request, SaveBlock $saveBlock, string $id): JsonResponse
    {
        return CmsResponse::result($saveBlock->execute($request->toInput($id)), static fn (CmsBlock $b): array => CmsPresenter::block($b));
    }

    public function destroy(Request $request, DeleteBlock $deleteBlock, string $id): JsonResponse
    {
        return CmsResponse::result($deleteBlock->execute(new CmsActionInput(ActorResolver::from($request), $id)));
    }
}
