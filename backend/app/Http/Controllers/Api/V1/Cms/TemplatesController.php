<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Cms;

use App\Application\Ports\Cms\CmsQueries;
use App\Application\UseCases\Cms\CmsActionInput;
use App\Application\UseCases\Cms\DeleteTemplate;
use App\Application\UseCases\Cms\SaveTemplate;
use App\Domain\Cms\CmsTemplate;
use App\Domain\Shared\ErrorCode;
use App\Http\Controllers\Controller;
use App\Http\Presenters\Cms\CmsPresenter;
use App\Http\Presenters\Cms\CmsResponse;
use App\Http\Requests\Cms\PagesIndexRequest;
use App\Http\Requests\Cms\SaveTemplateRequest;
use App\Http\Responses\ApiResponse;
use App\Http\Support\ActorResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Plantillas de página (`/admin/cms/templates`): CRUD; las de fábrica no se borran (`409 builtin_template`). */
final class TemplatesController extends Controller
{
    public function index(PagesIndexRequest $request, CmsQueries $queries): JsonResponse
    {
        return ApiResponse::data(array_map(CmsPresenter::template(...), $queries->templates($request->localeOf())));
    }

    public function store(SaveTemplateRequest $request, SaveTemplate $saveTemplate): JsonResponse
    {
        return CmsResponse::result($saveTemplate->execute($request->toInput(null)), static fn (CmsTemplate $t): array => CmsPresenter::template($t), 201);
    }

    public function show(CmsQueries $queries, string $id): JsonResponse
    {
        $template = $queries->template($id);

        return $template === null ? ApiResponse::failure(ErrorCode::NotFound, 'La plantilla no existe') : ApiResponse::data(CmsPresenter::template($template));
    }

    public function update(SaveTemplateRequest $request, SaveTemplate $saveTemplate, string $id): JsonResponse
    {
        return CmsResponse::result($saveTemplate->execute($request->toInput($id)), static fn (CmsTemplate $t): array => CmsPresenter::template($t));
    }

    public function destroy(Request $request, DeleteTemplate $deleteTemplate, string $id): JsonResponse
    {
        return CmsResponse::result($deleteTemplate->execute(new CmsActionInput(ActorResolver::from($request), $id)));
    }
}
