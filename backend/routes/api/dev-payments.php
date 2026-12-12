<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\Dev\CheckoutController;
use Illuminate\Support\Facades\Route;

/*
 * Rutas de desarrollo: Pago simulado (página /dev/checkout del front, anónima).
 * routes/api.php las incluye dentro de /api/v1/dev con el middleware EnsureDevTools (404 fuera de desarrollo).
 */
Route::get('checkout/{folio}', [CheckoutController::class, 'show']);
Route::post('checkout/{folio}/pay', [CheckoutController::class, 'pay']);
