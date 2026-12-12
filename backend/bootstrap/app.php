<?php

use App\Application\Errors\ConcurrencyError;
use App\Application\Errors\SlotTakenError;
use App\Domain\Shared\DomainError;
use App\Http\Middleware\UseForwardedClientIp;
use App\Http\Responses\ApiResponse;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // En Plesk Apache suele ir detrás de nginx: se confía en el proxy para detectar https y la IP real.
        $middleware->trustProxies(at: '*');
        // Las llamadas salen del servidor del front: la IP del visitante llega en `X-Client-Ip`, firmada con la clave de
        // servicio. Va antes que los límites de uso, que cuentan por IP.
        $middleware->prepend(UseForwardedClientIp::class);
        // API sin páginas: una ruta protegida sin token responde 401 en JSON (nunca redirige a una ruta "login" que no existe).
        $middleware->redirectGuestsTo(static fn () => null);
        // Límite de uso general de la API (definido en FoundationServiceProvider).
        $middleware->throttleApi();
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Todo lo de /api responde JSON, con el mismo sobre de errores que los fallos de negocio.
        $exceptions->shouldRenderJsonWhen(
            static fn (Request $request, Throwable $e): bool => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(static fn (AuthenticationException $e, Request $request) => ApiResponse::error(
            'unauthenticated', 'Inicia sesión para continuar', [], Response::HTTP_UNAUTHORIZED,
        ));
        $exceptions->render(static fn (ValidationException $e, Request $request) => ApiResponse::error(
            'validation_failed', 'Los datos enviados no son válidos', ['fields' => $e->errors()], Response::HTTP_UNPROCESSABLE_ENTITY,
        ));
        $exceptions->render(static fn (AccessDeniedHttpException $e, Request $request) => ApiResponse::error(
            'forbidden', 'No tienes permiso para hacer esto', [], Response::HTTP_FORBIDDEN,
        ));
        $exceptions->render(static fn (ModelNotFoundException|NotFoundHttpException $e, Request $request) => ApiResponse::error(
            'not_found', 'No se encontró lo que buscas', [], Response::HTTP_NOT_FOUND,
        ));
        // Cuerpo más grande que post_max_size de PHP (p. ej. la solicitud de aliado con sus cinco documentos): archivo no válido.
        $exceptions->render(static fn (PostTooLargeException $e, Request $request) => ApiResponse::error(
            'upload_invalid', 'Los archivos superan el tamaño permitido', [], Response::HTTP_REQUEST_ENTITY_TOO_LARGE,
        ));
        $exceptions->render(static fn (TooManyRequestsHttpException $e, Request $request) => ApiResponse::error(
            'too_many_requests', 'Demasiados intentos; espera un momento', [], Response::HTTP_TOO_MANY_REQUESTS,
        ));
        $exceptions->render(static fn (ConcurrencyError $e, Request $request) => ApiResponse::error(
            'concurrency_conflict', 'Otra persona modificó esto al mismo tiempo; inténtalo de nuevo', [], Response::HTTP_CONFLICT,
        ));
        $exceptions->render(static fn (SlotTakenError $e, Request $request) => ApiResponse::error(
            'slot_taken', $e->getMessage(), [], Response::HTTP_CONFLICT,
        ));
        // Un DomainError que se lanza (en lugar de devolverse en un Result) es una violación de invariante: un bug.
        $exceptions->render(static fn (DomainError $e, Request $request) => ApiResponse::domainError($e));

        // Cualquier otra excepción HTTP conserva su estado; el resto es un error del servidor sin detalles internos.
        $exceptions->render(static function (Throwable $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }
            if ($e instanceof HttpExceptionInterface) {
                return ApiResponse::error('http_error', $e->getMessage() ?: 'Error de la petición', [], $e->getStatusCode());
            }

            return null; // Laravel responde 500 en JSON (con traza solo si APP_DEBUG=true).
        });
    })->create();
