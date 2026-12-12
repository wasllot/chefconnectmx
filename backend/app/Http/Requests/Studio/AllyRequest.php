<?php

declare(strict_types=1);

namespace App\Http\Requests\Studio;

use App\Application\Actor;
use App\Application\UserRole;
use App\Domain\Shared\LocalizedText;
use App\Http\Responses\ApiResponse;
use App\Http\Support\ActorResolver;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Base de las peticiones del panel del aliado. Solo valida la FORMA (tipos, enteros, longitudes); las reglas de negocio las
 * decide el caso de uso. Una sesión que no es de aliado recibe `403 forbidden` antes de validar el cuerpo (el caso de uso lo
 * vuelve a comprobar: esto solo evita describirle el formulario a quien no puede usarlo).
 *
 * Ojo con el middleware global de Laravel: recorta los textos (`TrimStrings`) y convierte `""` en `null`
 * (`ConvertEmptyStringsToNull`), así que los textos admiten `null` y aquí se leen como cadena vacía.
 */
abstract class AllyRequest extends FormRequest
{
    /** Límite de los textos bilingües (el mismo del esquema del editor de paquetes del front anterior). */
    protected const TEXT_MAX = 2000;

    /** Rango de los enteros (cantidades, minutos): lo que esté dentro lo decide el dominio; fuera, es un error de forma. */
    protected const INT_LIMIT = 1_000_000;

    public function authorize(): bool
    {
        return ActorResolver::from($this)->role === UserRole::Ally;
    }

    public function actor(): Actor
    {
        return ActorResolver::from($this);
    }

    protected function failedAuthorization(): never
    {
        throw new HttpResponseException(ApiResponse::error(
            'forbidden',
            'Esta sección es para aliados',
            [],
            Response::HTTP_FORBIDDEN,
        ));
    }

    /**
     * Reglas de un `LocalizedText` (`{ es, en }`) en `$key`.
     *
     * @return array<string, list<string>>
     */
    protected static function localizedRules(string $key, int $max = self::TEXT_MAX): array
    {
        return [
            $key => ['required', 'array'],
            "{$key}.es" => ['present', 'nullable', 'string', "max:{$max}"],
            "{$key}.en" => ['present', 'nullable', 'string', "max:{$max}"],
        ];
    }

    /** @return list<string> */
    protected static function intRules(string ...$extra): array
    {
        return ['integer', 'min:'.-self::INT_LIMIT, 'max:'.self::INT_LIMIT, ...$extra];
    }

    protected function localized(string $key): LocalizedText
    {
        return self::toLocalized($this->validated($key));
    }

    /** `{ es, en }` ya validado → `LocalizedText` (un `null` es cadena vacía). */
    protected static function toLocalized(mixed $value): LocalizedText
    {
        $value = is_array($value) ? $value : [];

        return new LocalizedText(self::asString($value['es'] ?? null), self::asString($value['en'] ?? null));
    }

    protected static function asString(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    protected static function asStringOrNull(mixed $value): ?string
    {
        return $value === null ? null : self::asString($value);
    }

    /**
     * Lista de cadenas ya validada (un `null` dentro de la lista es cadena vacía).
     *
     * @return list<string>
     */
    protected static function asStrings(mixed $value): array
    {
        return is_array($value) ? array_values(array_map(self::asString(...), $value)) : [];
    }
}
