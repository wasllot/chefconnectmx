<?php

declare(strict_types=1);

use App\Application\ReadModels\Panels\AdminTable;
use App\Http\Controllers\Api\V1\Panels\AdminDashboardController;
use App\Http\Controllers\Api\V1\Panels\AdminTablesController;
use App\Http\Controllers\Api\V1\Panels\AdminUsersController;
use App\Http\Controllers\Api\V1\Panels\AllyPanelController;
use App\Http\Controllers\Api\V1\Panels\AllyRequestsController;
use Illuminate\Support\Facades\Route;

/*
 * Rutas de: Paneles: listados paginados del administrador, estadísticas, calendario y ganancias del aliado, usuarios y roles.
 * Este archivo lo incluye routes/api.php dentro del prefijo /api/v1 y con el middleware `api`. Contrato: docs/API-PANELS.md.
 *
 * Todas piden sesión (`auth:sanctum`). La autorización (administrador, o aliado dueño del perfil) la decide cada caso de uso.
 */
Route::middleware('auth:sanctum')->prefix('panel')->group(function (): void {
    $tables = array_map(static fn (AdminTable $table): string => $table->value, AdminTable::cases());

    Route::prefix('admin')->group(function () use ($tables): void {
        Route::get('overview', [AdminDashboardController::class, 'overview']);
        Route::get('timeseries', [AdminDashboardController::class, 'timeseries']);
        Route::get('queue', [AdminDashboardController::class, 'queue']);

        // `{folio}` acepta el folio o el UUID de la reserva (acuerdo 1 de docs/API.md).
        Route::get('bookings/{folio}/timeline', [AdminTablesController::class, 'timeline']);
        Route::put('users/{id}/role', [AdminUsersController::class, 'role'])->whereUuid('id');

        Route::get('{table}/export', [AdminTablesController::class, 'export'])->whereIn('table', $tables);
        Route::get('{table}', [AdminTablesController::class, 'index'])->whereIn('table', $tables);
    });

    Route::prefix('ally')->group(function (): void {
        // De quién es el panel (la vista de solo lectura del administrador la usa para su barra y su título).
        Route::get('summary', [AllyPanelController::class, 'summary']);
        Route::get('today', [AllyPanelController::class, 'today']);
        // Bandeja de solicitudes con el detalle completo (F5, docs/API-F5-OPERACION.md).
        Route::get('requests', AllyRequestsController::class);
        Route::get('calendar', [AllyPanelController::class, 'calendar']);
        Route::get('earnings/export', [AllyPanelController::class, 'earningsExport']);
        Route::get('earnings', [AllyPanelController::class, 'earnings']);
        Route::get('stats', [AllyPanelController::class, 'stats']);
        Route::get('reviews', [AllyPanelController::class, 'reviews']);
    });
});
