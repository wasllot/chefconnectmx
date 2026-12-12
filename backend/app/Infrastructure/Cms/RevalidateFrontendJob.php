<?php

declare(strict_types=1);

namespace App\Infrastructure\Cms;

use App\Application\Ports\Clock;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\Factory as HttpClient;
use Illuminate\Queue\InteractsWithQueue;
use RuntimeException;

/**
 * Aviso de revalidación al front (encolado): `POST {FRONTEND_URL}/api/revalidate` con el cuerpo JSON
 * `{ "tags": [...], "paths": [...], "timestamp": <segundos UTC> }` y las cabeceras `X-Timestamp` (los mismos segundos) y
 * `X-Signature: <hex de HMAC-SHA256(cuerpo crudo, REVALIDATE_SECRET)>`. El front rechaza firmas inválidas y marcas de más de
 * 5 minutos, así que la marca y la firma se calculan **al enviar** (no al encolar): un aviso que esperó en la cola o que se
 * reintenta sigue siendo válido. Se reintenta 3 veces (30 s, 2 min); si igual falla queda en `failed_jobs` y en el log.
 */
final class RevalidateFrontendJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 3;

    public int $timeout = 15;

    /**
     * @param  list<string>  $tags
     * @param  list<string>  $paths
     */
    public function __construct(
        public readonly string $endpoint,
        public readonly string $secret,
        public readonly array $tags,
        public readonly array $paths,
        /** Cuándo se encoló (segundos UTC); solo informativo: la marca firmada es la del envío. */
        public readonly int $queuedAt,
    ) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [30, 120];
    }

    public function handle(HttpClient $http, Clock $clock): void
    {
        $timestamp = $clock->now()->getTimestamp();
        $body = self::body($this->tags, $this->paths, $timestamp);
        $response = $http->timeout(10)
            ->withHeaders([
                'X-Signature' => hash_hmac('sha256', $body, $this->secret),
                'X-Timestamp' => (string) $timestamp,
            ])
            ->withBody($body, 'application/json')
            ->post($this->endpoint);

        if (! $response->successful()) {
            throw new RuntimeException("El front respondió {$response->status()} a la revalidación");
        }
    }

    /**
     * Cuerpo exacto que se firma.
     *
     * @param  list<string>  $tags
     * @param  list<string>  $paths
     */
    public static function body(array $tags, array $paths, int $timestamp): string
    {
        return (string) json_encode(['tags' => $tags, 'paths' => $paths, 'timestamp' => $timestamp], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
