<?php

declare(strict_types=1);

namespace App\Domain\Shared;

/**
 * Catálogo único de códigos de error de negocio (equivale a `ERROR_CODES` de `shared/errors.ts`).
 *
 * Los códigos son estables: el front los usa para mostrar el mensaje traducido y el estado HTTP se
 * decide por código. Existe una prueba de paridad (`ErrorCodeParityTest`) que compara este enum con el
 * catálogo del código TypeScript original.
 */
enum ErrorCode: string
{
    // Genéricos
    case InvariantViolation = 'invariant_violation';
    case NotFound = 'not_found';
    case Forbidden = 'forbidden';
    case ConcurrencyConflict = 'concurrency_conflict';

    // Reserva: creación
    case LeadTimeTooShort = 'lead_time_too_short';
    case AllyNotBookable = 'ally_not_bookable';
    case PackageNotBookable = 'package_not_bookable';
    case GuestsOutOfRange = 'guests_out_of_range';
    case AddressOutsideAllyZones = 'address_outside_ally_zones';
    case AllyUnavailable = 'ally_unavailable';
    case SelectionInvalid = 'selection_invalid';
    case HealthConsentRequired = 'health_consent_required';
    case TermsNotAccepted = 'terms_not_accepted';

    // Reserva: transiciones
    case InvalidTransition = 'invalid_transition';
    case ResponseDeadlinePassed = 'response_deadline_passed';
    case PaymentDeadlinePassed = 'payment_deadline_passed';
    case SlotTaken = 'slot_taken';
    case BookingNotCancellable = 'booking_not_cancellable';
    case RefundNotApplicable = 'refund_not_applicable';

    // Pagos
    case PaymentMismatch = 'payment_mismatch';
    case InvalidWebhookSignature = 'invalid_webhook_signature';
    case PaymentGatewayFailure = 'payment_gateway_failure';

    // Catálogo / precios
    case PriceTiersInvalid = 'price_tiers_invalid';
    case PriceTierNotFound = 'price_tier_not_found';
    case PackageInvalid = 'package_invalid';
    case PackageCountOutOfRange = 'package_count_out_of_range';

    // Aliados
    case AllyApplicationInvalid = 'ally_application_invalid';
    case ExperienceBelowMinimum = 'experience_below_minimum';
    case InvalidClabe = 'invalid_clabe';
    case InvalidCurp = 'invalid_curp';
    case InvalidRfc = 'invalid_rfc';

    // Cuentas
    case InvalidCredentials = 'invalid_credentials';
    case EmailAlreadyRegistered = 'email_already_registered';
    case WeakPassword = 'weak_password';
    case EmailNotVerified = 'email_not_verified';
    case ValidationFailed = 'validation_failed';

    // Perfil del aliado
    case PublishBlocked = 'publish_blocked';
    case AvailabilityInvalid = 'availability_invalid';

    // Archivos
    case UploadInvalid = 'upload_invalid';
    case UploadFailed = 'upload_failed';

    // Liquidaciones
    case PayoutNotDue = 'payout_not_due';
    // Dinero y riesgo (F5): retenciones de pago, CLABE bloqueada y reclamaciones con plazos y resultados.
    case PayoutOnHold = 'payout_on_hold';
    case PayoutBlocked = 'payout_blocked';
    case ClabeBlocked = 'clabe_blocked';
    case ClaimResponseClosed = 'claim_response_closed';
    case ClaimResolutionInvalid = 'claim_resolution_invalid';

    // Reclamaciones y reseñas
    case ClaimWindowClosed = 'claim_window_closed';
    case ReviewNotAllowed = 'review_not_allowed';
    case InvalidRating = 'invalid_rating';

    // Operación de reservas (F5): alergias y check-in del aliado
    case AllergyDetailsInvalid = 'allergy_details_invalid';
    case AllergiesNotConfirmed = 'allergies_not_confirmed';
    case CheckInOutOfOrder = 'check_in_out_of_order';
    case CheckInWindowClosed = 'check_in_window_closed';
}
