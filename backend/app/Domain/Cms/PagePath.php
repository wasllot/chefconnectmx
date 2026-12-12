<?php

declare(strict_types=1);

namespace App\Domain\Cms;

use App\Domain\Shared\Locale;
use App\Domain\Shared\Result;
use App\Domain\Shared\Text;

/**
 * Ruta de una página del builder, sin prefijo de idioma: `/` (portada), `/nosotros`, `/guias/sayulita`.
 *
 * Se normaliza (minúsculas, una sola barra, sin barra final) y se valida: segmentos tipo slug (`a-z`, `0-9` y guiones), hasta
 * 4 niveles y 190 caracteres, y el primer segmento no puede ser uno reservado por las rutas en código del front (§6.2).
 */
final readonly class PagePath
{
    public const MAX_LENGTH = 190;

    public const MAX_SEGMENTS = 4;

    public const MAX_SEGMENT_LENGTH = 80;

    private const SEGMENT = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/';

    private function __construct(public string $value) {}

    public static function root(): self
    {
        return new self('/');
    }

    /** Ruta ya validada (leída de la base de datos). */
    public static function trusted(string $value): self
    {
        return new self($value);
    }

    /**
     * Normalización tolerante (para buscar, no para guardar): sin query ni fragmento, minúsculas, barra inicial, sin barras
     * repetidas ni barra final.
     */
    public static function normalize(string $raw): string
    {
        $value = preg_split('/[?#]/', Text::trim($raw), 2)[0] ?? '';
        $value = '/'.ltrim(mb_strtolower(str_replace('\\', '/', $value)), '/');
        $value = (string) preg_replace('#/+#', '/', $value);

        return $value === '/' ? '/' : rtrim($value, '/');
    }

    /**
     * @param  list<string>|null  $reserved  Primeros segmentos prohibidos (por defecto `ReservedSegments::ALL`).
     * @param  list<string>|null  $editable  Rutas exactas permitidas aunque su primer segmento esté reservado (por defecto
     *                                       `ReservedSegments::EDITABLE_PATHS`).
     * @return Result<self>
     */
    public static function parse(string $raw, ?array $reserved = null, ?array $editable = null): Result
    {
        if (Text::trim($raw) === '') {
            return CmsError::invalid('path', 'La ruta es obligatoria', 'invalid_path');
        }
        if (preg_match('/[?#]/', $raw) === 1) {
            return CmsError::invalid('path', 'La ruta no puede llevar "?" ni "#"', 'invalid_path');
        }

        $value = self::normalize($raw);
        if ($value === '/') {
            return Result::ok(self::root());
        }
        if (strlen($value) > self::MAX_LENGTH) {
            return CmsError::invalid('path', 'La ruta no puede pasar de '.self::MAX_LENGTH.' caracteres', 'invalid_path');
        }

        $segments = explode('/', substr($value, 1));
        if (count($segments) > self::MAX_SEGMENTS) {
            return CmsError::invalid('path', 'La ruta no puede tener más de '.self::MAX_SEGMENTS.' niveles', 'invalid_path');
        }
        foreach ($segments as $segment) {
            if (strlen($segment) > self::MAX_SEGMENT_LENGTH || preg_match(self::SEGMENT, $segment) !== 1) {
                return CmsError::invalid(
                    'path',
                    "El segmento \"{$segment}\" solo puede llevar letras minúsculas sin acentos, números y guiones",
                    'invalid_path',
                );
            }
        }

        // Páginas en código que el CMS puede reemplazar (con respaldo a la de código): solo la ruta exacta.
        if (in_array($value, $editable ?? ReservedSegments::EDITABLE_PATHS, true)) {
            return Result::ok(new self($value));
        }
        if (in_array($segments[0], $reserved ?? ReservedSegments::ALL, true)) {
            return CmsError::invalid(
                'path',
                "La ruta \"/{$segments[0]}\" está reservada por el sitio; elige otra",
                'reserved_path',
                ['segment' => $segments[0]],
            );
        }

        return Result::ok(new self($value));
    }

    public function isRoot(): bool
    {
        return $this->value === '/';
    }

    /** @return list<string> */
    public function segments(): array
    {
        return $this->isRoot() ? [] : explode('/', substr($this->value, 1));
    }

    /** Ruta pública con el prefijo de idioma: `/es` (portada) o `/es/nosotros`. */
    public function localized(Locale $locale): string
    {
        return '/'.$locale->value.($this->isRoot() ? '' : $this->value);
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }
}
