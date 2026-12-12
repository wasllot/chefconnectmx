<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Cms;

use App\Application\Ports\Cms\CmsQueries;
use App\Http\Controllers\Controller;
use App\Http\Presenters\Cms\CachedJson;
use App\Http\Presenters\Cms\CmsPresenter;
use App\Http\Requests\Cms\LocaleRequest;
use Symfony\Component\HttpFoundation\Response;

/** `GET /cms/globals?locale=es`: `{ header, footer, announcement, contact }` publicados (null los nunca publicados). */
final class PublicGlobalsController extends Controller
{
    public function __invoke(LocaleRequest $request, CmsQueries $queries): Response
    {
        return CachedJson::respond($request, CmsPresenter::publishedGlobals($queries->globals($request->locale())), 60, 600);
    }
}
