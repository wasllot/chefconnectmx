<?php

declare(strict_types=1);

namespace App\Providers;

use App\Application\Ports\Clock;
use App\Application\Ports\IdGenerator;
use App\Application\Ports\UnitOfWork;
use App\Domain\Rules\BusinessRules;
use App\Infrastructure\Persistence\MySqlUnitOfWork;
use App\Infrastructure\System\SystemClock;
use App\Infrastructure\System\UuidIdGenerator;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/** Piezas transversales: reloj, identificadores, unidad de trabajo, reglas de negocio y límites de uso de la API. */
final class FoundationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Clock::class, SystemClock::class);
        $this->app->singleton(IdGenerator::class, UuidIdGenerator::class);
        $this->app->singleton(UnitOfWork::class, MySqlUnitOfWork::class);

        $this->app->singleton(BusinessRules::class, static function (): BusinessRules {
            /** @var array{commission_bps: ?int, gateway_fee_on_fulfilled: ?string, operations?: array<string, mixed>} $rules */
            $rules = config('chefconnect.rules');

            return BusinessRules::create(
                commissionBps: $rules['commission_bps'],
                gatewayFeeOnFulfilledBooking: $rules['gateway_fee_on_fulfilled'],
                operations: $rules['operations'] ?? [],
            );
        });
    }

    public function boot(): void
    {
        // Límite general de la API: por persona autenticada o, si no hay sesión, por IP.
        RateLimiter::for('api', static fn (Request $request): Limit => Limit::perMinute(300)
            ->by($request->user()?->getAuthIdentifier() ?? $request->ip()));

        // Intentos de inicio de sesión, registro y recuperación: por IP y por correo (frena la adivinación de contraseñas).
        RateLimiter::for('auth', static fn (Request $request): array => [
            Limit::perMinute(20)->by('ip:'.$request->ip()),
            Limit::perMinute(8)->by('email:'.mb_strtolower((string) $request->input('email')).'|'.$request->ip()),
        ]);
    }
}
