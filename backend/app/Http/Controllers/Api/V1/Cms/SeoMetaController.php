<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Cms;

use App\Application\Ports\Cms\SeoEntityDirectory;
use App\Application\Ports\Cms\SeoEntityRef;
use App\Application\Ports\Cms\SeoQueries;
use App\Application\UseCases\Seo\CheckKeyphrase;
use App\Application\UseCases\Seo\SaveSeoMeta;
use App\Domain\Seo\SeoEntityType;
use App\Domain\Seo\SeoMeta;
use App\Domain\Shared\ErrorCode;
use App\Http\Controllers\Controller;
use App\Http\Presenters\Cms\CmsResponse;
use App\Http\Presenters\Cms\SeoPresenter;
use App\Http\Requests\Cms\KeyphraseCheckRequest;
use App\Http\Requests\Cms\LocaleRequest;
use App\Http\Requests\Cms\SeoMetaRequest;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * Metadatos SEO por página o entidad (`/admin/seo/meta/{entityType}/{entityId}?locale=`) y la comprobación de frase clave ya
 * usada. Sin metadatos guardados, `GET` responde los valores por defecto con `exists: false`.
 */
final class SeoMetaController extends Controller
{
    public function show(LocaleRequest $request, SeoQueries $seo, SeoEntityDirectory $directory, string $entityType, string $entityId): JsonResponse
    {
        $type = SeoEntityType::tryFrom($entityType);
        if ($type === null || $directory->label($type, $entityId, $request->locale()) === null) {
            return ApiResponse::failure(ErrorCode::NotFound, 'No existe esa página o entidad');
        }
        $meta = $seo->meta($type, $entityId, $request->locale());

        return ApiResponse::data($meta === null
            ? SeoPresenter::meta(SeoMeta::defaults($type, $entityId, $request->locale()), false)
            : SeoPresenter::meta($meta, true));
    }

    public function update(SeoMetaRequest $request, SaveSeoMeta $saveMeta, string $entityType, string $entityId): JsonResponse
    {
        $type = SeoEntityType::tryFrom($entityType);
        if ($type === null) {
            return ApiResponse::failure(ErrorCode::NotFound, 'Tipo de entidad desconocido');
        }

        return CmsResponse::result($saveMeta->execute($request->toInput($type, $entityId)), static fn (SeoMeta $m): array => SeoPresenter::meta($m, true));
    }

    public function keyphrase(KeyphraseCheckRequest $request, CheckKeyphrase $check): JsonResponse
    {
        return ApiResponse::data(['usedBy' => array_map(static fn (SeoEntityRef $r): array => SeoPresenter::entityRef($r), $check->execute($request->toInput()))]);
    }
}
