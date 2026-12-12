<?php

declare(strict_types=1);

namespace App\Http\Requests\Bookings;

use App\Application\UseCases\Bookings\SubmitBookingRequestInput;
use App\Domain\Booking\Allergen;
use App\Domain\Booking\AllergySeverity;
use App\Domain\Booking\BookingSelection;
use App\Domain\Booking\InvoiceData;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * `POST /bookings`: las propiedades de `SubmitBookingRequestInput` **sin** `dinerId` (sale del token). Aquí solo se revisa la
 * forma (mismos límites que el formulario del TS); las reglas de negocio (anticipación, invitados, platillos, zona, horario,
 * consentimiento, T&C…) las decide el caso de uso con su código de error.
 */
final class StoreBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string|ValidationRule|\Stringable>> */
    public function rules(): array
    {
        return [
            'allyId' => ['required', 'string', 'uuid'],
            'packageId' => ['required', 'string', 'uuid'],
            'zoneId' => ['required', 'string', 'uuid'],
            'startsAt' => IsoInstant::rules(),
            'address' => ['required', 'string', 'min:5', 'max:300'],
            'guests' => ['required', 'integer', 'min:1', 'max:200'],
            'selections' => ['present', 'array', 'max:50'],
            'selections.*' => ['array:courseId,dishId'],
            'selections.*.courseId' => ['required', 'string', 'uuid'],
            'selections.*.dishId' => ['required', 'string', 'uuid'],
            'dietaryRestrictions' => ['nullable', 'string', 'max:1000'],
            'hasHealthRestrictions' => ['required', 'boolean'],
            'healthConsent' => ['required', 'boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'invoice' => ['nullable', 'array:rfc,legalName,postalCode,taxRegime,cfdiUse'],
            'invoice.rfc' => ['required_with:invoice', 'string', 'max:13'],
            'invoice.legalName' => ['required_with:invoice', 'string', 'max:300'],
            'invoice.postalCode' => ['required_with:invoice', 'string', 'max:10'],
            'invoice.taxRegime' => ['required_with:invoice', 'string', 'max:10'],
            'invoice.cfdiUse' => ['required_with:invoice', 'string', 'max:10'],
            'acceptedTerms' => ['required', 'boolean'],
            // Alergias estructuradas (P-05). La coherencia con la gravedad y el texto la decide el dominio.
            'allergens' => ['sometimes', 'array', 'max:'.count(Allergen::cases())],
            'allergens.*' => ['string', Rule::in(Allergen::values())],
            'allergySeverity' => ['sometimes', 'string', Rule::enum(AllergySeverity::class)],
        ];
    }

    public function toInput(string $dinerId): SubmitBookingRequestInput
    {
        /** @var list<array{courseId: string, dishId: string}> $selections */
        $selections = array_values((array) $this->validated('selections', []));
        /** @var array{rfc: string, legalName: string, postalCode: string, taxRegime: string, cfdiUse: string}|null $invoice */
        $invoice = $this->validated('invoice');

        return new SubmitBookingRequestInput(
            dinerId: $dinerId,
            allyId: (string) $this->validated('allyId'),
            packageId: (string) $this->validated('packageId'),
            zoneId: (string) $this->validated('zoneId'),
            startsAt: IsoInstant::parse((string) $this->validated('startsAt')),
            address: (string) $this->validated('address'),
            guests: (int) $this->validated('guests'),
            selections: array_map(
                static fn (array $selection): BookingSelection => new BookingSelection($selection['courseId'], $selection['dishId']),
                $selections,
            ),
            dietaryRestrictions: $this->optionalString('dietaryRestrictions'),
            hasHealthRestrictions: $this->boolean('hasHealthRestrictions'),
            healthConsent: $this->boolean('healthConsent'),
            notes: $this->optionalString('notes'),
            invoice: $invoice === null ? null : new InvoiceData(
                rfc: mb_strtoupper($invoice['rfc']),
                legalName: $invoice['legalName'],
                postalCode: $invoice['postalCode'],
                taxRegime: $invoice['taxRegime'],
                cfdiUse: $invoice['cfdiUse'],
            ),
            acceptedTerms: $this->boolean('acceptedTerms'),
            allergens: array_map(
                static fn (string $code): Allergen => Allergen::from($code),
                array_values(array_filter((array) $this->validated('allergens', []), 'is_string')),
            ),
            allergySeverity: AllergySeverity::tryFrom((string) $this->validated('allergySeverity', 'none')) ?? AllergySeverity::None,
        );
    }

    private function optionalString(string $key): ?string
    {
        $value = $this->validated($key);

        return is_string($value) ? $value : null;
    }
}
