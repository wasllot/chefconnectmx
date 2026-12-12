<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\Cms\NotFoundReportController;
use App\Http\Controllers\Api\V1\Cms\PublicGlobalsController;
use App\Http\Controllers\Api\V1\Cms\PublicPagesController;
use App\Http\Controllers\Api\V1\Cms\PublicSeoController;
use App\Http\Controllers\Api\V1\Cms\RedirectSnapshotController;
use App\Http\Middleware\Cms\EnsureInternalKey;
use Illuminate\Support\Facades\Route;

/*
 * Rutas de: Contenido público del sitio: páginas del builder, globales, redirecciones, SEO resuelto (docs/research/03 §6.5).
 * Este archivo lo incluye routes/api.php dentro del prefijo /api/v1 y con el middleware `api`. Contrato en docs/API-CMS.md.
 *
 * Todas públicas salvo `POST /cms/not-found` (clave de servicio `X-Internal-Key`). Las lecturas responden con `ETag` y
 * `Cache-Control` públicos (admiten `If-None-Match` → 304), salvo la vista previa (sin caché).
 */
Route::prefix('cms')->group(function (): void {
    Route::get('pages/resolve', [PublicPagesController::class, 'resolve']);
    Route::get('pages/preview', [PublicPagesController::class, 'preview']);
    Route::get('pages/index', [PublicPagesController::class, 'index']);
    Route::get('globals', PublicGlobalsController::class);
    Route::get('redirects/snapshot', RedirectSnapshotController::class);
    Route::post('not-found', NotFoundReportController::class)->middleware([EnsureInternalKey::class, 'throttle:cms-not-found']);
});

Route::prefix('seo')->group(function (): void {
    Route::get('settings', [PublicSeoController::class, 'settings']);
    Route::get('resolve', [PublicSeoController::class, 'resolve']);
    Route::get('index', [PublicSeoController::class, 'index']);
});
