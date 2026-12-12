<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Cms;

use App\Application\Ports\Cms\CmsQueries;
use App\Application\Ports\Cms\SeoQueries;
use App\Application\UseCases\Cms\ArchivePage;
use App\Application\UseCases\Cms\CmsActionInput;
use App\Application\UseCases\Cms\CreatePage;
use App\Application\UseCases\Cms\DuplicatePage;
use App\Application\UseCases\Cms\TranslatePage;
use App\Application\UseCases\Cms\UpdatePage;
use App\Domain\Seo\SeoEntityType;
use App\Domain\Shared\ErrorCode;
use App\Http\Controllers\Controller;
use App\Http\Presenters\Cms\CmsPresenter;
use App\Http\Presenters\Cms\CmsResponse;
use App\Http\Presenters\Cms\SeoPresenter;
use App\Http\Requests\Cms\CreatePageRequest;
use App\Http\Requests\Cms\DuplicatePageRequest;
use App\Http\Requests\Cms\ListPagesRequest;
use App\Http\Requests\Cms\TranslatePageRequest;
use App\Http\Requests\Cms\UpdatePageRequest;
use App\Http\Responses\ApiResponse;
use App\Http\Support\ActorResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Páginas del builder en el panel: listado, alta, detalle, edición, archivo, duplicado y traducción (`/admin/cms/pages`). */
final class PagesController extends Controller
{
    public function index(ListPagesRequest $request, CmsQueries $queries): JsonResponse
    {
        return ApiResponse::data(CmsPresenter::paginated($queries->listPages($request->filter()), CmsPresenter::row(...)));
    }

    public function store(CreatePageRequest $request, CreatePage $createPage): JsonResponse
    {
        return CmsResponse::result($createPage->execute($request->toInput()), static fn (string $id): array => ['pageId' => $id], 201);
    }

    /** `{ page, draft, published, scheduled, seo, translations }`: `draft` es la versión de trabajo (la más reciente). */
    public function show(CmsQueries $queries, SeoQueries $seo, string $id): JsonResponse
    {
        $row = $queries->pageRow($id);
        if ($row === null) {
            return ApiResponse::failure(ErrorCode::NotFound, 'La página no existe');
        }
        $page = $row->page;
        $draft = $queries->latestVersion($page->id);
        $published = $page->publishedVersionId === null ? null : $queries->versionById($page->publishedVersionId);
        $scheduled = $page->scheduledVersionId === null ? null : $queries->versionById($page->scheduledVersionId);
        $meta = $seo->meta(SeoEntityType::Page, $page->id, $page->locale);

        return ApiResponse::data([
            'page' => CmsPresenter::row($row),
            'draft' => $draft === null ? null : CmsPresenter::version($draft),
            'published' => $published === null ? null : CmsPresenter::version($published),
            'scheduled' => $scheduled === null ? null : CmsPresenter::version($scheduled),
            'seo' => $meta === null ? null : SeoPresenter::meta($meta, true),
            'translations' => array_map(CmsPresenter::translation(...), $row->translations),
        ]);
    }

    public function update(UpdatePageRequest $request, UpdatePage $updatePage, string $id): JsonResponse
    {
        return CmsResponse::result($updatePage->execute($request->toInput($id)));
    }

    public function destroy(Request $request, ArchivePage $archivePage, string $id): JsonResponse
    {
        return CmsResponse::result($archivePage->execute(new CmsActionInput(ActorResolver::from($request), $id)));
    }

    public function duplicate(DuplicatePageRequest $request, DuplicatePage $duplicatePage, string $id): JsonResponse
    {
        return CmsResponse::result($duplicatePage->execute($request->toInput($id)), static fn (string $pageId): array => ['pageId' => $pageId], 201);
    }

    public function translate(TranslatePageRequest $request, TranslatePage $translatePage, string $id): JsonResponse
    {
        return CmsResponse::result($translatePage->execute($request->toInput($id)), static fn (string $pageId): array => ['pageId' => $pageId], 201);
    }
}
