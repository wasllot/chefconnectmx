<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Cms;

use App\Application\Ports\Cms\SeoQueries;
use App\Application\UseCases\Seo\SaveSeoTemplates;
use App\Http\Controllers\Controller;
use App\Http\Presenters\Cms\CmsResponse;
use App\Http\Presenters\Cms\SeoPresenter;
use App\Http\Requests\Cms\SaveSeoTemplatesRequest;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;

/** Plantillas SEO por tipo e idioma (`/admin/seo/templates`, solo administrador). Responde siempre las 10 (tipo × idioma). */
final class SeoTemplatesController extends Controller
{
    public function show(SeoQueries $seo): JsonResponse
    {
        return ApiResponse::data(array_map(SeoPresenter::template(...), $seo->templates()));
    }

    public function update(SaveSeoTemplatesRequest $request, SaveSeoTemplates $saveTemplates, SeoQueries $seo): JsonResponse
    {
        $result = $saveTemplates->execute($request->toInput());

        return $result->isErr()
            ? CmsResponse::error($result->error())
            : ApiResponse::data(array_map(SeoPresenter::template(...), $seo->templates()));
    }
}
