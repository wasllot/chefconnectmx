<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\Catalog\CatalogController;
use App\Http\Controllers\Api\V1\Catalog\MetaController;
use Illuminate\Support\Facades\Route;

/*
 * Rutas de: Catálogo público (aliados, zonas, cocinas) y `GET /meta`. Todas públicas y de solo lectura.
 * Este archivo lo incluye routes/api.php dentro del prefijo /api/v1 y con el middleware `api`.
 */
Route::get('meta', MetaController::class);

Route::prefix('catalog')->group(function (): void {
    Route::get('allies', [CatalogController::class, 'allies']);
    Route::get('allies/{type}/{slug}', [CatalogController::class, 'profile']);
    Route::get('slugs', [CatalogController::class, 'slugs']);
    Route::get('zones', [CatalogController::class, 'zones']);
    Route::get('cuisines', [CatalogController::class, 'cuisines']);
});
