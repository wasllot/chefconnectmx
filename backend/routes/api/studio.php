<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\Studio\AvailabilityController;
use App\Http\Controllers\Api\V1\Studio\DishController;
use App\Http\Controllers\Api\V1\Studio\PackageController;
use App\Http\Controllers\Api\V1\Studio\PhotoController;
use App\Http\Controllers\Api\V1\Studio\ProfileController;
use App\Http\Controllers\Api\V1\Studio\StudioController;
use Illuminate\Support\Facades\Route;

/*
 * Rutas de: Panel del aliado (tabla «Panel del aliado» de docs/API.md, salvo `POST /ally-applications`, que es del alta de
 * aliados). Este archivo lo incluye routes/api.php dentro del prefijo /api/v1 y con el middleware `api`.
 *
 * Todas piden sesión (`auth:sanctum`). `GET /ally/studio` sirve a cualquier sesión; las demás son del aliado dueño del perfil
 * (lo decide cada caso de uso; las peticiones con cuerpo además rechazan con 403 a quien no es aliado antes de validar).
 * Multipart con PUT: el cliente manda POST con `_method=PUT` (o `X-HTTP-Method-Override`), que Laravel acepta.
 */
Route::middleware('auth:sanctum')->prefix('ally')->group(function (): void {
    Route::get('studio', StudioController::class);

    Route::patch('profile', [ProfileController::class, 'update']);
    Route::put('payout-account', [ProfileController::class, 'payoutAccount']);
    Route::post('publish', [ProfileController::class, 'publish']);
    Route::post('unpublish', [ProfileController::class, 'unpublish']);

    Route::post('dishes', [DishController::class, 'save']);
    Route::delete('dishes/{id}', [DishController::class, 'archive']);

    Route::put('packages', [PackageController::class, 'save']);
    Route::delete('packages/{id}', [PackageController::class, 'archive']);

    Route::put('availability', AvailabilityController::class);

    Route::post('gallery', [PhotoController::class, 'addToGallery']);
    Route::delete('gallery', [PhotoController::class, 'removeFromGallery']);
    Route::put('avatar', [PhotoController::class, 'setAvatar']);
});
