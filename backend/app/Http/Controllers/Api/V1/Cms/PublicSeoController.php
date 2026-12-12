<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Cms;

use App\Application\UseCases\Seo\GetSeoIndex;
use App\Application\UseCases\Seo\GetSeoSettings;
use App\Application\UseCases\Seo\ResolveEntitySeo;
use App\Http\Controllers\Controller;
use App\Http\Presenters\Cms\CachedJson;
use App\Http\Presenters\Cms\CmsResponse;
use App\Http\Presenters\Cms\SeoPresenter;
use App\Http\Requests\Cms\SeoResolveRequest;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * SEO público: `GET /seo/settings` (robots, Organization, verificaciones), `GET /seo/resolve` (aliados, zonas, ocasiones,
 * listado) y `GET /seo/index` (índice de entidades para el sitemap).
 */
final class PublicSeoController extends Controller
{
    public function settings(Request $request, GetSeoSettings $getSettings): Response
    {
        return CachedJson::respond($request, SeoPresenter::publicSettings($getSettings->execute()), 300, 3600);
    }

    public function resolve(SeoResolveRequest $request, ResolveEntitySeo $resolve): Response
    {
        $result = $resolve->execute($request->toInput());

        return $result->isErr()
            ? CmsResponse::error($result->error())
            : CachedJson::respond($request, SeoPresenter::resolved($result->value()), 300, 3600);
    }

    /** `GET /seo/index`: entidades públicas con rutas e inclusión en el sitemap por idioma, en una sola llamada. */
    public function index(Request $request, GetSeoIndex $index): Response
    {
        return CachedJson::respond($request, ['items' => array_map(SeoPresenter::indexEntry(...), $index->execute())], 300, 3600);
    }
}
