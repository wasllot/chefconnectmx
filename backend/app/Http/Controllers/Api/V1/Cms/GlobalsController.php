<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Cms;

use App\Application\Ports\Cms\CmsQueries;
use App\Application\UseCases\Cms\GlobalActionInput;
use App\Application\UseCases\Cms\PublishGlobal;
use App\Application\UseCases\Cms\SaveGlobalDraft;
use App\Domain\Cms\GlobalKey;
use App\Domain\Cms\SiteGlobal;
use App\Domain\Shared\ErrorCode;
use App\Http\Controllers\Controller;
use App\Http\Presenters\Cms\CmsPresenter;
use App\Http\Presenters\Cms\CmsResponse;
use App\Http\Requests\Cms\LocaleRequest;
use App\Http\Requests\Cms\SaveGlobalRequest;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;

/** Globales en el panel (`header`, `footer`, `announcement`, `contact`): ver borrador y publicado, guardar borrador y publicar. */
final class GlobalsController extends Controller
{
    public function show(LocaleRequest $request, CmsQueries $queries, string $key): JsonResponse
    {
        $globalKey = GlobalKey::tryFrom($key);
        if ($globalKey === null) {
            return self::unknown();
        }
        $global = $queries->global($globalKey, $request->locale());

        return ApiResponse::data($global === null ? CmsPresenter::emptyGlobal($globalKey, $request->locale()) : CmsPresenter::global($global));
    }

    public function update(SaveGlobalRequest $request, SaveGlobalDraft $saveDraft, string $key): JsonResponse
    {
        $globalKey = GlobalKey::tryFrom($key);

        return $globalKey === null
            ? self::unknown()
            : CmsResponse::result($saveDraft->execute($request->toInput($globalKey)), static fn (SiteGlobal $g): array => CmsPresenter::global($g));
    }

    public function publish(LocaleRequest $request, PublishGlobal $publishGlobal, string $key): JsonResponse
    {
        $globalKey = GlobalKey::tryFrom($key);
        if ($globalKey === null) {
            return self::unknown();
        }

        return CmsResponse::result(
            $publishGlobal->execute(new GlobalActionInput($request->actor(), $globalKey, $request->locale())),
            static fn (): mixed => null,
        );
    }

    private static function unknown(): JsonResponse
    {
        return ApiResponse::failure(ErrorCode::NotFound, 'Ese global no existe (header, footer, announcement o contact)');
    }
}
