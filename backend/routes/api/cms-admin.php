<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\Cms\BlocksController;
use App\Http\Controllers\Api\V1\Cms\GlobalsController;
use App\Http\Controllers\Api\V1\Cms\MediaController;
use App\Http\Controllers\Api\V1\Cms\MediaFoldersController;
use App\Http\Controllers\Api\V1\Cms\NotFoundController;
use App\Http\Controllers\Api\V1\Cms\PagePublicationController;
use App\Http\Controllers\Api\V1\Cms\PagesController;
use App\Http\Controllers\Api\V1\Cms\PageVersionsController;
use App\Http\Controllers\Api\V1\Cms\RedirectsController;
use App\Http\Controllers\Api\V1\Cms\SeoAuditController;
use App\Http\Controllers\Api\V1\Cms\SeoMetaController;
use App\Http\Controllers\Api\V1\Cms\SeoSettingsController;
use App\Http\Controllers\Api\V1\Cms\SeoTemplatesController;
use App\Http\Controllers\Api\V1\Cms\TemplatesController;
use App\Http\Middleware\Cms\EnsureCmsEditor;
use Illuminate\Support\Facades\Route;

/*
 * Rutas de: Administración de contenido: páginas, versiones, publicación, globales, bloques, plantillas, medios, SEO, redirecciones y 404.
 * Este archivo lo incluye routes/api.php dentro del prefijo /api/v1 y con el middleware `api`. Contrato en docs/API-CMS.md.
 *
 * Todas exigen sesión y el rol `editor` o `admin` (403 a cualquier otro); plantillas y ajustes SEO, solo `admin`. Los casos de
 * uso vuelven a autorizar con el `Actor` del token.
 */
Route::middleware(['auth:sanctum', EnsureCmsEditor::class])->prefix('admin')->group(function (): void {
    Route::prefix('cms')->group(function (): void {
        Route::get('pages', [PagesController::class, 'index']);
        Route::post('pages', [PagesController::class, 'store']);
        Route::get('pages/{id}', [PagesController::class, 'show']);
        Route::patch('pages/{id}', [PagesController::class, 'update']);
        Route::delete('pages/{id}', [PagesController::class, 'destroy']);
        Route::post('pages/{id}/duplicate', [PagesController::class, 'duplicate']);
        Route::post('pages/{id}/translate', [PagesController::class, 'translate']);

        Route::get('pages/{id}/versions', [PageVersionsController::class, 'index']);
        Route::get('pages/{id}/versions/{versionNo}', [PageVersionsController::class, 'show']);
        Route::put('pages/{id}/draft', [PageVersionsController::class, 'saveDraft']);
        Route::post('pages/{id}/restore', [PageVersionsController::class, 'restore']);

        Route::post('pages/{id}/publish', [PagePublicationController::class, 'publish']);
        Route::post('pages/{id}/unpublish', [PagePublicationController::class, 'unpublish']);
        Route::post('pages/{id}/preview-token', [PagePublicationController::class, 'previewToken']);

        Route::get('globals/{key}', [GlobalsController::class, 'show']);
        Route::put('globals/{key}', [GlobalsController::class, 'update']);
        Route::post('globals/{key}/publish', [GlobalsController::class, 'publish']);

        Route::get('blocks', [BlocksController::class, 'index']);
        Route::post('blocks', [BlocksController::class, 'store']);
        Route::get('blocks/{id}', [BlocksController::class, 'show']);
        Route::put('blocks/{id}', [BlocksController::class, 'update']);
        Route::delete('blocks/{id}', [BlocksController::class, 'destroy']);

        Route::get('templates', [TemplatesController::class, 'index']);
        Route::post('templates', [TemplatesController::class, 'store']);
        Route::get('templates/{id}', [TemplatesController::class, 'show']);
        Route::put('templates/{id}', [TemplatesController::class, 'update']);
        Route::delete('templates/{id}', [TemplatesController::class, 'destroy']);
    });

    Route::get('media/folders', [MediaFoldersController::class, 'index']);
    Route::post('media/folders', [MediaFoldersController::class, 'store']);
    Route::patch('media/folders/{id}', [MediaFoldersController::class, 'update']);
    Route::delete('media/folders/{id}', [MediaFoldersController::class, 'destroy']);
    Route::get('media', [MediaController::class, 'index']);
    Route::post('media', [MediaController::class, 'store']);
    Route::get('media/{id}', [MediaController::class, 'show']);
    Route::patch('media/{id}', [MediaController::class, 'update']);
    Route::delete('media/{id}', [MediaController::class, 'destroy']);
    Route::get('media/{id}/usage', [MediaController::class, 'usage']);

    Route::prefix('seo')->group(function (): void {
        Route::get('meta/{entityType}/{entityId}', [SeoMetaController::class, 'show']);
        Route::put('meta/{entityType}/{entityId}', [SeoMetaController::class, 'update']);
        Route::get('keyphrase/check', [SeoMetaController::class, 'keyphrase']);
        Route::get('audit', [SeoAuditController::class, 'audit']);
        Route::get('links/suggest', [SeoAuditController::class, 'suggest']);

        Route::get('not-found', [NotFoundController::class, 'index']);
        Route::patch('not-found/{id}', [NotFoundController::class, 'update'])->whereNumber('id');
        Route::post('not-found/{id}/redirect', [NotFoundController::class, 'redirect'])->whereNumber('id');

        Route::middleware(EnsureCmsEditor::class.':admin')->group(function (): void {
            Route::get('templates', [SeoTemplatesController::class, 'show']);
            Route::put('templates', [SeoTemplatesController::class, 'update']);
            Route::get('settings', [SeoSettingsController::class, 'show']);
            Route::put('settings', [SeoSettingsController::class, 'update']);
        });
    });

    Route::get('redirects/export', [RedirectsController::class, 'export']);
    Route::post('redirects/import', [RedirectsController::class, 'import']);
    Route::post('redirects/test', [RedirectsController::class, 'test']);
    Route::get('redirects', [RedirectsController::class, 'index']);
    Route::post('redirects', [RedirectsController::class, 'store']);
    Route::patch('redirects/{id}', [RedirectsController::class, 'update']);
    Route::delete('redirects/{id}', [RedirectsController::class, 'destroy']);
});
