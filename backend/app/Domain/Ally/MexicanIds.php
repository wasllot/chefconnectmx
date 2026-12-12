<?php

declare(strict_types=1);

namespace App\Domain\Ally;

use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\Result;
use App\Domain\Shared\Text;

/** Validadores de identificadores mexicanos: CLABE, CURP y RFC. Devuelven el valor normalizado. */
final class MexicanIds
{
    private const CURP_PATTERN = '/^[A-Z][AEIOUX][A-Z]{2}[0-9]{2}(0[1-9]|1[0-2])(0[1-9]|[12][0-9]|3[01])[HMX](AS|BC|BS|CC|CL|CM|CS|CH|DF|DG|GT|GR|HG|JC|MC|MN|MS|NT|NL|OC|PL|QT|QR|SP|SL|SR|TC|TS|TL|VZ|YN|ZS|NE)[B-DF-HJ-NP-TV-Z]{3}[A-Z0-9][0-9]$/D';

    /** RFC de persona física (13 caracteres) o moral (12). */
    private const RFC_PATTERN = '/^[A-ZÑ&]{3,4}[0-9]{2}(0[1-9]|1[0-2])(0[1-9]|[12][0-9]|3[01])[A-Z0-9]{3}$/Du';

    /**
     * CLABE: 18 dígitos; el último es un dígito verificador (pesos 3-7-1 repetidos, módulo 10).
     * Se valida para evitar transferencias a cuentas inexistentes por un error de captura.
     * Acepta espacios y guiones de separación y devuelve los 18 dígitos limpios.
     *
     * @return Result<string>
     */
    public static function parseClabe(string $input): Result
    {
        $clabe = str_replace('-', '', Text::removeWhitespace($input));
        if (preg_match('/^[0-9]{18}$/D', $clabe) !== 1) {
            return Result::fail(ErrorCode::InvalidClabe, 'La CLABE debe tener 18 dígitos');
        }

        $weights = [3, 7, 1];
        $sum = 0;
        for ($i = 0; $i < 17; $i++) {
            $sum += ((int) $clabe[$i] * $weights[$i % 3]) % 10;
        }
        $checkDigit = (10 - ($sum % 10)) % 10;

        return $checkDigit === (int) $clabe[17]
            ? Result::ok($clabe)
            : Result::fail(ErrorCode::InvalidClabe, 'El dígito verificador de la CLABE no coincide');
    }

    /**
     * CURP: recorta, pasa a mayúsculas y valida el formato (fecha, sexo, entidad, consonantes y dígitos).
     *
     * @return Result<string>
     */
    public static function parseCurp(string $input): Result
    {
        $curp = mb_strtoupper(Text::trim($input));

        return preg_match(self::CURP_PATTERN, $curp) === 1
            ? Result::ok($curp)
            : Result::fail(ErrorCode::InvalidCurp, 'El formato de la CURP no es válido');
    }

    /**
     * RFC de persona física o moral: recorta, pasa a mayúsculas y valida el formato.
     *
     * @return Result<string>
     */
    public static function parseRfc(string $input): Result
    {
        $rfc = mb_strtoupper(Text::trim($input));

        return preg_match(self::RFC_PATTERN, $rfc) === 1
            ? Result::ok($rfc)
            : Result::fail(ErrorCode::InvalidRfc, 'El formato del RFC no es válido');
    }
}
