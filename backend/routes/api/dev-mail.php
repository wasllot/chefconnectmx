<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\Dev\OutboxController;
use Illuminate\Support\Facades\Route;

/*
 * Rutas de desarrollo: Bandeja de correos de desarrollo (outbox_messages).
 * routes/api.php las incluye dentro de /api/v1/dev con el middleware EnsureDevTools (404 fuera de desarrollo).
 */
Route::get('outbox', OutboxController::class);
