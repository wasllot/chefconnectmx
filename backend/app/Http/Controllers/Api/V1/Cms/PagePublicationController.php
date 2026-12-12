<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Cms;

use App\Application\UseCases\Cms\CmsActionInput;
use App\Application\UseCases\Cms\IssuePreviewToken;
use App\Application\UseCases\Cms\PreviewLink;
use App\Application\UseCases\Cms\PublishOutcome;
use App\Application\UseCases\Cms\PublishPage;
use App\Application\UseCases\Cms\UnpublishPage;
use App\Http\Controllers\Controller;
use App\Http\Presenters\Cms\CmsPresenter;
use App\Http\Presenters\Cms\CmsResponse;
use App\Http\Requests\Cms\PreviewTokenRequest;
use App\Http\Requests\Cms\PublishPageRequest;
use App\Http\Support\ActorResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Publicar (ya o programado), despublicar y emitir un token de vista previa de una página. */
final class PagePublicationController extends Controller
{
    public function publish(PublishPageRequest $request, PublishPage $publishPage, string $id): JsonResponse
    {
        return CmsResponse::result(
            $publishPage->execute($request->toInput($id)),
            static fn (PublishOutcome $outcome): array => CmsPresenter::publishOutcome($outcome),
        );
    }

    public function unpublish(Request $request, UnpublishPage $unpublishPage, string $id): JsonResponse
    {
        return CmsResponse::result($unpublishPage->execute(new CmsActionInput(ActorResolver::from($request), $id)));
    }

    public function previewToken(PreviewTokenRequest $request, IssuePreviewToken $issueToken, string $id): JsonResponse
    {
        return CmsResponse::result(
            $issueToken->execute($request->toInput($id)),
            static fn (PreviewLink $link): array => CmsPresenter::previewLink($link),
        );
    }
}
