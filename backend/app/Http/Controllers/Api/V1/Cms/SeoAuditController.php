<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Cms;

use App\Application\UseCases\Seo\RunSeoAudit;
use App\Application\UseCases\Seo\SuggestLinks;
use App\Http\Controllers\Controller;
use App\Http\Presenters\Cms\SeoPresenter;
use App\Http\Requests\Cms\SuggestLinksRequest;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;

/** Auditoría SEO del sitio (`GET /admin/seo/audit`) y sugerencias de enlaces internos (`GET /admin/seo/links/suggest`). */
final class SeoAuditController extends Controller
{
    public function audit(RunSeoAudit $audit): JsonResponse
    {
        return ApiResponse::data(SeoPresenter::audit($audit->execute()));
    }

    public function suggest(SuggestLinksRequest $request, SuggestLinks $suggest): JsonResponse
    {
        return ApiResponse::data(array_map(SeoPresenter::linkSuggestion(...), $suggest->execute($request->toInput())));
    }
}
