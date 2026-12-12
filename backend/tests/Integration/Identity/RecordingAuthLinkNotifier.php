<?php

declare(strict_types=1);

namespace Tests\Integration\Identity;

use App\Application\Ports\AuthLinkNotifier;
use App\Application\Ports\Recipient;
use RuntimeException;

/** Doble del notificador de enlaces del correo: guarda lo que "se envió" (o falla, para probar el mejor esfuerzo). */
final class RecordingAuthLinkNotifier implements AuthLinkNotifier
{
    /** @var list<array{kind: string, to: Recipient, url: string}> */
    public array $sent = [];

    public bool $failing = false;

    public function sendEmailVerification(Recipient $to, string $url): void
    {
        $this->record('verify_email', $to, $url);
    }

    public function sendPasswordReset(Recipient $to, string $url): void
    {
        $this->record('reset_password', $to, $url);
    }

    /** El último enlace enviado. */
    public function lastUrl(): string
    {
        $last = end($this->sent);
        if ($last === false) {
            throw new RuntimeException('No se envió ningún enlace');
        }

        return $last['url'];
    }

    /** El código (`?code=`) del último enlace enviado. */
    public function lastCode(): string
    {
        return self::queryParam($this->lastUrl(), 'code');
    }

    public static function queryParam(string $url, string $name): string
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $value = $query[$name] ?? null;
        if (! is_string($value)) {
            throw new RuntimeException("El enlace no trae {$name}: {$url}");
        }

        return $value;
    }

    private function record(string $kind, Recipient $to, string $url): void
    {
        if ($this->failing) {
            throw new RuntimeException('El servidor de correo no responde');
        }
        $this->sent[] = ['kind' => $kind, 'to' => $to, 'url' => $url];
    }
}
