<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\Dev\RiskDevController;
use Illuminate\Support\Facades\Route;

/*
 * Rutas de desarrollo: Dinero y riesgo (contracargo simulado y servidor de correo caído).
 * routes/api.php las incluye dentro de /api/v1/dev con el middleware EnsureDevTools (404 fuera de desarrollo).
 */
Route::post('checkout/{folio}/chargeback', [RiskDevController::class, 'chargeback']);
Route::get('mail/outage', [RiskDevController::class, 'outage']);
Route::put('mail/outage', [RiskDevController::class, 'setOutage']);
