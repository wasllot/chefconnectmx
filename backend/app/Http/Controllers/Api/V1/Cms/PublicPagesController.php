<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Cms;

use App\Application\Ports\Cms\CmsQueries;
use App\Application\UseCases\Cms\PreviewPage;
use App\Application\UseCases\Cms\ResolvePage;
use App\Http\Controllers\Controller;
use App\Http\Presenters\Cms\CachedJson;
use App\Http\Presenters\Cms\CmsPresenter;
use App\Http\Presenters\Cms\CmsResponse;
use App\Http\Requests\Cms\PagesIndexRequest;
use App\Http\Requests\Cms\PreviewPageRequest;
use App\Http\Requests\Cms\ResolvePageRequest;
use Symfony\Component\HttpFoundation\Response;

/**
 * Páginas del builder para el sitio público: `GET /cms/pages/resolve` (con `ETag`/`304` y caché pública de 60 s),
 * `GET /cms/pages/preview` (borrador con token firmado, sin caché) y `GET /cms/pages/index` (sitemap).
 */
final class PublicPagesController extends Controller
{
    public function resolve(ResolvePageRequest $request, ResolvePage $resolvePage): Response
    {
        $result = $resolvePage->execute($request->toInput());

        return $result->isErr()
            ? CmsResponse::error($result->error())
            : CachedJson::respond($request, CmsPresenter::resolution($result->value()), 60, 600);
    }

    public function preview(PreviewPageRequest $request, PreviewPage $previewPage): Response
    {
        $result = $previewPage->execute($request->toInput());

        return $result->isErr()
            ? CmsResponse::error($result->error())
            : CachedJson::private(['page' => CmsPresenter::resolvedPage($result->value())]);
    }

    public function index(PagesIndexRequest $request, CmsQueries $queries): Response
    {
        return CachedJson::respond($request, array_map(CmsPresenter::sitemapEntry(...), $queries->sitemap($request->localeOf())), 300, 3600);
    }
}
