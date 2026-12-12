<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Catalog;

use App\Application\ReadModels\CatalogReader;
use App\Domain\Ally\AllyType;
use App\Http\Controllers\Controller;
use App\Http\Presenters\CatalogPresenter;
use App\Http\Requests\Catalog\CatalogSearchRequest;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/** Catálogo público (RF-01, RF-03): solo aliados aprobados y publicados. No requiere sesión. */
final class CatalogController extends Controller
{
    /** `GET /catalog/allies`: tarjetas del catálogo según los filtros. */
    public function allies(CatalogSearchRequest $request, CatalogReader $catalog): JsonResponse
    {
        return ApiResponse::data(CatalogPresenter::allyList($catalog->search($request->filters())));
    }

    /** `GET /catalog/allies/{type}/{slug}`: perfil público; `404` si no existe o no está publicado. */
    public function profile(string $type, string $slug, CatalogReader $catalog): JsonResponse
    {
        // El tipo como en el TS (`chef`, `mixologist`, `sommelier`); también se acepta el segmento de URL en español (`mixologo`).
        $allyType = AllyType::tryFrom($type) ?? AllyType::fromUrlSegment($type);
        $profile = $allyType === null ? null : $catalog->getProfile($allyType, $slug);

        return $profile === null
            ? ApiResponse::error('not_found', 'No se encontró el perfil', [], Response::HTTP_NOT_FOUND)
            : ApiResponse::data(CatalogPresenter::allyProfile($profile));
    }

    /** `GET /catalog/slugs`: tipo, slug y última modificación de cada aliado público (sitemap). */
    public function slugs(CatalogReader $catalog): JsonResponse
    {
        return ApiResponse::data(array_map(CatalogPresenter::publicSlug(...), $catalog->listPublicSlugs()));
    }

    /** `GET /catalog/zones` */
    public function zones(CatalogReader $catalog): JsonResponse
    {
        return ApiResponse::data(array_map(CatalogPresenter::zone(...), $catalog->listZones()));
    }

    /** `GET /catalog/cuisines` */
    public function cuisines(CatalogReader $catalog): JsonResponse
    {
        return ApiResponse::data(array_map(CatalogPresenter::cuisine(...), $catalog->listCuisines()));
    }
}
