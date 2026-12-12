<?php

declare(strict_types=1);

namespace App\Domain\Seo;

use App\Domain\Shared\Text;

/** Frase clave para comparar ("¿ya se usa en otra página?"): minúsculas, sin acentos (la ñ se conserva) y espacios simples. */
final class Keyphrase
{
    private const FOLD = [
        'á' => 'a', 'à' => 'a', 'ä' => 'a', 'â' => 'a', 'é' => 'e', 'è' => 'e', 'ë' => 'e', 'ê' => 'e', 'í' => 'i', 'ì' => 'i',
        'ï' => 'i', 'î' => 'i', 'ó' => 'o', 'ò' => 'o', 'ö' => 'o', 'ô' => 'o', 'ú' => 'u', 'ù' => 'u', 'ü' => 'u', 'û' => 'u',
    ];

    public static function normalize(string $phrase): string
    {
        $folded = strtr(mb_strtolower(Text::trim($phrase)), self::FOLD);
        $folded = (string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $folded);

        return mb_substr(Text::trim((string) preg_replace('/\s+/u', ' ', $folded)), 0, 100);
    }
}
