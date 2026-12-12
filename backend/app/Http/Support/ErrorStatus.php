<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Shared\ErrorCode;

/** Estado HTTP de cada código de error de negocio. Lo no listado es 422 (la petición es válida pero la regla de negocio la rechaza). */
final class ErrorStatus
{
    public static function for(ErrorCode $code): int
    {
        return match ($code->value) {
            'invalid_credentials', 'invalid_webhook_signature' => 401,
            'forbidden', 'email_not_verified' => 403,
            'not_found' => 404,
            'concurrency_conflict', 'slot_taken', 'email_already_registered' => 409,
            'payment_gateway_failure', 'upload_failed' => 502,
            'invariant_violation' => 500,
            default => 422,
        };
    }
}
