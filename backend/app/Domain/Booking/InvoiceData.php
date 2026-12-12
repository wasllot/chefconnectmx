<?php

declare(strict_types=1);

namespace App\Domain\Booking;

use JsonSerializable;
use TypeError;

/**
 * Datos fiscales que el comensal captura para solicitar factura (CFDI).
 * Se guardan en `bookings.invoice` como JSON con `toArray()` y se rehidratan con `fromArray()`.
 */
final readonly class InvoiceData implements JsonSerializable
{
    public function __construct(
        public string $rfc,
        public string $legalName,
        public string $postalCode,
        public string $taxRegime,
        public string $cfdiUse,
    ) {}

    /**
     * Reconstruye los datos desde el JSON persistido. Lanza `TypeError` si falta un campo de texto.
     *
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $text = static function (string $key) use ($data): string {
            $value = $data[$key] ?? null;
            if (! is_string($value)) {
                throw new TypeError("invoice.{$key} debe ser texto");
            }

            return $value;
        };

        return new self($text('rfc'), $text('legalName'), $text('postalCode'), $text('taxRegime'), $text('cfdiUse'));
    }

    /**
     * @return array{rfc: string, legalName: string, postalCode: string, taxRegime: string, cfdiUse: string}
     */
    public function toArray(): array
    {
        return [
            'rfc' => $this->rfc,
            'legalName' => $this->legalName,
            'postalCode' => $this->postalCode,
            'taxRegime' => $this->taxRegime,
            'cfdiUse' => $this->cfdiUse,
        ];
    }

    /**
     * @return array{rfc: string, legalName: string, postalCode: string, taxRegime: string, cfdiUse: string}
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
