<?php

declare(strict_types=1);

namespace App\Application\UseCases\Bookings;

use App\Application\Ports\BookingNotifier;
use App\Application\Ports\BookingRepository;
use App\Application\Ports\Clock;
use App\Application\Ports\IdGenerator;
use App\Application\Ports\Repositories;
use App\Application\Ports\UnitOfWork;
use App\Application\ReadModels\BookingQueries;
use App\Application\ReadModels\CatalogReader;
use App\Application\UseCases\Identity\IdentitySettings;
use App\Application\UseCases\Support\BestEffort;
use App\Domain\Booking\Booking;
use App\Domain\Booking\Deadlines;
use App\Domain\Booking\RequestBookingInput;
use App\Domain\Catalog\AvailabilityPolicy;
use App\Domain\Catalog\MenuPackageValidator;
use App\Domain\Pricing\PriceTiers;
use App\Domain\Rules\BusinessRules;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\MexicoTime;
use App\Domain\Shared\Result;
use App\Domain\Shared\Text;
use Psr\Log\LoggerInterface;

/**
 * Solicitud de reserva (RF-07): sin pago. Valida todo en el servidor, calcula los montos a partir de los precios publicados y
 * nunca confía en cifras del navegador.
 *
 * La versión vigente de los T&C que el comensal acepta (`termsVersion` del TS) es la misma que se guarda al registrarse: se
 * toma de `IdentitySettings` (configuración `chefconnect.terms_version`).
 */
final readonly class SubmitBookingRequest
{
    public function __construct(
        private CatalogReader $catalog,
        private BookingRepository $bookings,
        private BookingQueries $queries,
        private UnitOfWork $uow,
        private BookingNotifier $notifier,
        private Clock $clock,
        private IdGenerator $ids,
        private LoggerInterface $logger,
        private BusinessRules $rules,
        private IdentitySettings $settings,
    ) {}

    /** @return Result<SubmitBookingRequestOutput> */
    public function execute(SubmitBookingRequestInput $input): Result
    {
        $now = $this->clock->now();

        if (! $input->acceptedTerms) {
            return Result::fail(ErrorCode::TermsNotAccepted, 'Debes aceptar los Términos y Condiciones');
        }

        $lead = Deadlines::validateLeadTime($now, $input->startsAt, $this->rules);
        if ($lead->isErr()) {
            return $lead;
        }

        $context = $this->catalog->getBookingContext($input->allyId, $input->packageId);
        if ($context === null || ! $context->package->active) {
            return Result::fail(ErrorCode::PackageNotBookable, 'El paquete no está disponible');
        }
        if (! $context->ally->status->isBookable() || ! $context->ally->published) {
            return Result::fail(ErrorCode::AllyNotBookable, 'El aliado no está disponible');
        }
        if (! in_array($input->zoneId, $context->ally->zoneIds, true)) {
            return Result::fail(ErrorCode::AddressOutsideAllyZones, 'El aliado no atiende esa zona');
        }

        $package = $context->package;
        $guests = MenuPackageValidator::validateGuestCount($package, $input->guests);
        if ($guests->isErr()) {
            return $guests;
        }
        $selections = MenuPackageValidator::validateSelections($package, $input->selections);
        if ($selections->isErr()) {
            return $selections;
        }
        $quote = PriceTiers::quote($package->tiers, $input->guests, $this->rules);
        if ($quote->isErr()) {
            return $quote;
        }

        $endsAt = MexicoTime::addMinutes($input->startsAt, $package->durationMinutes);
        $weekStart = MexicoTime::startOfLocalWeek($input->startsAt);
        $held = $this->bookings->heldEvents($input->allyId, $weekStart, MexicoTime::addDays($weekStart, 7));
        $hosting = AvailabilityPolicy::canHostEvent($context->ally->availability, $input->startsAt, $endsAt, $held);
        if ($hosting->isErr()) {
            return $hosting;
        }

        // Con alérgenos la solicitud lleva datos de salud aunque no se marque la casilla (P-05).
        $hasHealthRestrictions = $input->hasHealthRestrictions || $input->allergens !== [];
        $booking = Booking::request(new RequestBookingInput(
            id: $this->ids->uuid(),
            folio: $this->ids->folio(),
            dinerId: $input->dinerId,
            allyId: $input->allyId,
            packageId: $input->packageId,
            zoneId: $input->zoneId,
            startsAt: $input->startsAt,
            durationMinutes: $package->durationMinutes,
            address: Text::trim($input->address),
            quote: $quote->value(),
            selections: $selections->value(),
            dietaryRestrictions: self::trimmedOrNull($input->dietaryRestrictions),
            hasHealthRestrictions: $hasHealthRestrictions,
            sensitiveDataConsentAt: $hasHealthRestrictions && $input->healthConsent ? $now : null,
            notes: self::trimmedOrNull($input->notes),
            invoice: $input->invoice,
            termsVersion: $this->settings->termsVersion,
            now: $now,
            allergens: $input->allergens,
            allergySeverity: $input->allergySeverity,
        ), $this->rules);
        if ($booking->isErr()) {
            return $booking;
        }

        $request = $booking->value();
        /** @var Booking $saved */
        $saved = $this->uow->run(static fn (Repositories $repositories): Booking => $repositories->bookings->insert($request));

        BestEffort::run($this->logger, 'requestReceived', function () use ($saved): void {
            $view = $this->queries->getViewById($saved->id());
            if ($view !== null) {
                $this->notifier->requestReceived($view);
            }
        });

        return Result::ok(new SubmitBookingRequestOutput($saved->id(), $saved->props->folio));
    }

    /** `value?.trim() || null` del TS: un texto vacío o solo con espacios es "sin valor". */
    private static function trimmedOrNull(?string $value): ?string
    {
        $trimmed = $value === null ? '' : Text::trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
