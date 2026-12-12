<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Cms;

use App\Application\Ports\Cms\SeoQueries;
use App\Application\UseCases\Seo\SaveSeoSettings;
use App\Domain\Seo\SeoSettings;
use App\Http\Controllers\Controller;
use App\Http\Presenters\Cms\CmsResponse;
use App\Http\Presenters\Cms\SeoPresenter;
use App\Http\Requests\Cms\SaveSeoSettingsRequest;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;

/** Ajustes SEO del sitio (`/admin/seo/settings`, solo administrador). */
final class SeoSettingsController extends Controller
{
    public function show(SeoQueries $seo): JsonResponse
    {
        return ApiResponse::data(SeoPresenter::settings($seo->settings()));
    }

    public function update(SaveSeoSettingsRequest $request, SaveSeoSettings $saveSettings): JsonResponse
    {
        return CmsResponse::result($saveSettings->execute($request->toInput()), static fn (SeoSettings $s): array => SeoPresenter::settings($s));
    }
}
