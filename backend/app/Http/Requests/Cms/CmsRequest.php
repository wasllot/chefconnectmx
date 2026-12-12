<?php

declare(strict_types=1);

namespace App\Http\Requests\Cms;

use App\Application\Actor;
use App\Domain\Shared\Locale;
use App\Http\Support\ActorResolver;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Foundation\Http\FormRequest;
use Throwable;

/**
 * Base de las peticiones del CMS: valida la forma (las reglas de negocio las aplica el caso de uso) y ofrece lectores tipados de
 * lo validado. La autorización por rol la hace el middleware `EnsureCmsEditor` y, otra vez, el caso de uso.
 */
abstract class CmsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function actor(): Actor
    {
        return ActorResolver::from($this);
    }

    public function text(string $key): ?string
    {
        $value = $this->validated($key);

        return is_string($value) ? $value : null;
    }

    public function number(string $key): ?int
    {
        $value = $this->validated($key);

        return is_numeric($value) ? (int) $value : null;
    }

    public function flag(string $key): ?bool
    {
        $value = $this->validated($key);

        return $value === null ? null : filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE);
    }

    public function localeOf(string $key = 'locale'): ?Locale
    {
        return Locale::tryFrom((string) $this->validated($key));
    }

    /** Instante ISO-8601 validado con la regla `date`, en UTC. */
    public function instant(string $key): ?DateTimeImmutable
    {
        $value = $this->text($key);
        if ($value === null || $value === '') {
            return null;
        }
        try {
            return (new DateTimeImmutable($value, new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('UTC'));
        } catch (Throwable) {
            return null;
        }
    }

    /** Número de página (desde 1). */
    public function pageNumber(): int
    {
        return max(1, $this->number('page') ?? 1);
    }

    public function perPage(int $default): int
    {
        return max(1, min(100, $this->number('perPage') ?? $default));
    }

    /** ¿La petición trae la clave (aunque sea null)? */
    public function sent(string $key): bool
    {
        return array_key_exists($key, $this->validated());
    }
}
