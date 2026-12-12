<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Cms;

use App\Application\Ports\Clock;
use App\Application\Ports\Cms\SeoQueries;
use App\Application\UseCases\Cms\CmsActionInput;
use App\Application\UseCases\Seo\CreateRedirect;
use App\Application\UseCases\Seo\DeleteRedirect;
use App\Application\UseCases\Seo\ImportRedirects;
use App\Application\UseCases\Seo\ImportReport;
use App\Application\UseCases\Seo\RedirectsCsv;
use App\Application\UseCases\Seo\TestRedirect;
use App\Application\UseCases\Seo\UpdateRedirect;
use App\Domain\Seo\Redirects\RedirectRule;
use App\Http\Controllers\Controller;
use App\Http\Presenters\Cms\CmsPresenter;
use App\Http\Presenters\Cms\CmsResponse;
use App\Http\Presenters\Cms\SeoPresenter;
use App\Http\Requests\Cms\ImportRedirectsRequest;
use App\Http\Requests\Cms\ListRedirectsRequest;
use App\Http\Requests\Cms\SaveRedirectRequest;
use App\Http\Requests\Cms\TestRedirectRequest;
use App\Http\Requests\Cms\UpdateRedirectRequest;
use App\Http\Responses\ApiResponse;
use App\Http\Support\ActorResolver;
use DateTimeZone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Redirecciones (`/admin/redirects`): CRUD, importación/exportación CSV y probador de cadenas. */
final class RedirectsController extends Controller
{
    /** Marca de orden de bytes UTF-8: Excel la necesita para leer bien los acentos. */
    private const UTF8_BOM = "\xEF\xBB\xBF";

    public function index(ListRedirectsRequest $request, SeoQueries $seo): JsonResponse
    {
        return ApiResponse::data(CmsPresenter::paginated($seo->redirects($request->filter()), SeoPresenter::redirect(...)));
    }

    public function store(SaveRedirectRequest $request, CreateRedirect $create): JsonResponse
    {
        return CmsResponse::result($create->execute($request->toInput()), static fn (RedirectRule $r): array => ['id' => $r->id], 201);
    }

    public function update(UpdateRedirectRequest $request, UpdateRedirect $update, string $id): JsonResponse
    {
        return CmsResponse::result($update->execute($request->toInput($id)), static fn (): mixed => null);
    }

    public function destroy(Request $request, DeleteRedirect $delete, string $id): JsonResponse
    {
        return CmsResponse::result($delete->execute(new CmsActionInput(ActorResolver::from($request), $id)));
    }

    public function import(ImportRedirectsRequest $request, ImportRedirects $import): JsonResponse
    {
        return CmsResponse::result($import->execute($request->toInput()), static fn (ImportReport $r): array => SeoPresenter::importReport($r));
    }

    /** CSV con BOM UTF-8 (`source,target,code,type,preserve_query,active,origin,hits,note`), reimportable tal cual. */
    public function export(SeoQueries $seo, Clock $clock): Response
    {
        $date = $clock->now()->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d');

        return new Response(self::UTF8_BOM.RedirectsCsv::build($seo->allRedirects()), Response::HTTP_OK, [
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => "attachment; filename=\"redirecciones-{$date}.csv\"",
            'Cache-Control' => 'no-store',
        ]);
    }

    public function test(TestRedirectRequest $request, TestRedirect $test): JsonResponse
    {
        return ApiResponse::data(SeoPresenter::trace($test->execute($request->toInput())));
    }
}
