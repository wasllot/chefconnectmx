<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\Auth\EmailLinkController;
use App\Http\Controllers\Api\V1\Auth\PasswordController;
use App\Http\Controllers\Api\V1\Auth\RegistrationController;
use App\Http\Controllers\Api\V1\Auth\SessionController;
use Illuminate\Support\Facades\Route;

/*
 * Rutas de: Cuentas y sesión (registro, inicio de sesión, recuperación de contraseña).
 * Este archivo lo incluye routes/api.php dentro del prefijo /api/v1 y con el middleware `api`.
 *
 * Las que escriben llevan el límite `throttle:auth` (por IP y por correo, ver FoundationServiceProvider); las que necesitan
 * sesión, `auth:sanctum` (token Bearer).
 */
Route::prefix('auth')->group(function (): void {
    Route::middleware('throttle:auth')->group(function (): void {
        Route::post('register', RegistrationController::class);
        Route::post('login', [SessionController::class, 'login']);
        Route::post('password/forgot', [PasswordController::class, 'forgot']);
        Route::post('email-link/redeem', EmailLinkController::class);
    });

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::get('me', [SessionController::class, 'me']);
        Route::post('logout', [SessionController::class, 'logout'])->middleware('throttle:auth');
        Route::put('password', [PasswordController::class, 'update'])->middleware('throttle:auth');
    });
});
