<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Las rutas /api/v1/dev/* existen solo en desarrollo: APP_ENV=local, DEV_TOOLS=true y la pasarela simulada. En cualquier otro caso
 * responden 404, como si no existieran.
 */
final class EnsureDevTools
{
    public function handle(Request $request, Closure $next): Response
    {
        $enabled = app()->environment('local')
            && config('chefconnect.dev_tools') === true
            && config('chefconnect.payments.driver') === 'simulated';

        if (! $enabled) {
            throw new NotFoundHttpException;
        }

        return $next($request);
    }
}
