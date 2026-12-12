<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Cms;

use App\Application\UseCases\Seo\GetRedirectSnapshot;
use App\Http\Controllers\Controller;
use App\Http\Presenters\Cms\CachedJson;
use App\Http\Presenters\Cms\SeoPresenter;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `GET /cms/redirects/snapshot`: `{ version, rules: [{ m, s, t, c, q }] }` para el `proxy.ts`. El `ETag` es la versión: con
 * `If-None-Match` igual responde `304` sin cuerpo.
 */
final class RedirectSnapshotController extends Controller
{
    public function __invoke(Request $request, GetRedirectSnapshot $snapshot): Response
    {
        $current = $snapshot->execute();

        return CachedJson::withEtag($request, SeoPresenter::snapshot($current), $current->version, 'public, max-age=30, stale-while-revalidate=300');
    }
}
