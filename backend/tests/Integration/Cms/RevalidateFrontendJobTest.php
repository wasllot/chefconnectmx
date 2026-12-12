<?php

declare(strict_types=1);

namespace Tests\Integration\Cms;

use App\Infrastructure\Cms\RevalidateFrontendJob;
use DateTimeImmutable;
use Illuminate\Http\Client\Factory as HttpClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\FixedClock;
use Tests\TestCase;

/** El aviso de revalidación se firma al enviarse: uno que esperó en la cola más de 5 minutos sigue siendo válido. */
final class RevalidateFrontendJobTest extends TestCase
{
    private const SECRET = 'secreto-de-revalidacion';

    public function test_la_marca_y_la_firma_son_las_del_envio_no_las_del_encolado(): void
    {
        Http::fake(['*' => Http::response(['data' => ['revalidated' => true]])]);
        $sentAt = new DateTimeImmutable('2027-01-10T18:00:00Z');
        $job = new RevalidateFrontendJob(
            endpoint: 'http://front.test/api/revalidate',
            secret: self::SECRET,
            tags: ['cms:path:es:/nosotros'],
            paths: ['/es/nosotros'],
            queuedAt: $sentAt->getTimestamp() - 900,
        );

        $job->handle($this->app->make(HttpClient::class), new FixedClock($sentAt));

        Http::assertSent(static function (Request $request) use ($sentAt): bool {
            $expected = (string) $sentAt->getTimestamp();

            return $request->header('X-Timestamp')[0] === $expected
                && $request['timestamp'] === $sentAt->getTimestamp()
                && hash_equals(hash_hmac('sha256', $request->body(), self::SECRET), $request->header('X-Signature')[0]);
        });
    }
}
