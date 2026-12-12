<?php

declare(strict_types=1);

use App\Http\Middleware\EnsureDevTools;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/*
 * API de ChefConnectMX. Laravel ya aplica el prefijo /api y el grupo de middleware `api` (con límite de uso).
 * El contrato completo está en docs/API.md. Cada área vive en su propio archivo de routes/api/.
 */
Route::prefix('v1')->group(function (): void {
    // Comprobación de salud para el monitoreo del hosting (responde 200 si la base de datos contesta).
    Route::get('health', static function () {
        DB::select('select 1');

        return response()->json(['data' => ['status' => 'ok']]);
    });

    require __DIR__.'/api/auth.php';
    require __DIR__.'/api/catalog.php';
    require __DIR__.'/api/bookings.php';
    require __DIR__.'/api/studio.php';
    require __DIR__.'/api/back-office.php';
    require __DIR__.'/api/cms.php';
    require __DIR__.'/api/cms-admin.php';
    require __DIR__.'/api/panels.php';
    // Dinero y riesgo (F5): reclamaciones con evidencia, contracargos, antifraude de CLABE y bandeja de salida.
    require __DIR__.'/api/money-risk.php';
    // Herramientas de desarrollo: 404 salvo APP_ENV=local + DEV_TOOLS=true + pasarela simulada.
    Route::prefix('dev')->middleware(EnsureDevTools::class)->group(function (): void {
        require __DIR__.'/api/dev-payments.php';
        require __DIR__.'/api/dev-mail.php';
        require __DIR__.'/api/dev-risk.php';
    });
});
