<?php

declare(strict_types=1);

namespace App\Infrastructure\Cms;

use App\Application\Ports\Cms\PreviewGrant;
use App\Application\Ports\Cms\PreviewTokens;
use DateTimeImmutable;
use DateTimeZone;
use JsonException;

/**
 * Tokens de vista previa: `base64url(JSON {p: página, v: versión|null, e: vencimiento en segundos}) . "." . base64url(HMAC-SHA256)`
 * con `CMS_PREVIEW_SECRET` (o una clave derivada de `APP_KEY`). No se guardan en la base: el vencimiento va firmado.
 */
final class HmacPreviewTokens implements PreviewTokens
{
    public function __construct(private readonly string $secret) {}

    public function issue(PreviewGrant $grant): string
    {
        $payload = self::encode((string) json_encode([
            'p' => $grant->pageId,
            'v' => $grant->versionNo,
            'e' => $grant->expiresAt->getTimestamp(),
        ]));

        return $payload.'.'.self::encode(hash_hmac('sha256', $payload, $this->secret, true));
    }

    public function verify(string $token, DateTimeImmutable $now): ?PreviewGrant
    {
        $parts = explode('.', $token);
        if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
            return null;
        }
        [$payload, $signature] = $parts;
        if (! hash_equals(self::encode(hash_hmac('sha256', $payload, $this->secret, true)), $signature)) {
            return null;
        }
        try {
            $data = json_decode(self::decode($payload), true, 8, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }
        if (! is_array($data) || ! is_string($data['p'] ?? null) || ! is_int($data['e'] ?? null)) {
            return null;
        }
        $expiresAt = (new DateTimeImmutable('@'.$data['e']))->setTimezone(new DateTimeZone('UTC'));
        if ($expiresAt <= $now) {
            return null;
        }

        return new PreviewGrant($data['p'], is_int($data['v'] ?? null) ? $data['v'] : null, $expiresAt);
    }

    private static function encode(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    private static function decode(string $text): string
    {
        return (string) base64_decode(strtr($text, '-_', '+/'), true);
    }
}
