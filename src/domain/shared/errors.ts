/**
 * Catálogo único de códigos de error de negocio.
 *
 * Los códigos son estables (los usa la UI para mostrar el mensaje traducido) y
 * existe una prueba que verifica que cada código tenga mensaje en es y en.
 */
export const ERROR_CODES = [
  // Genéricos
  'invariant_violation',
  'not_found',
  'forbidden',
  'concurrency_conflict',
  // Reserva: creación
  'lead_time_too_short',
  'ally_not_bookable',
  'package_not_bookable',
  'guests_out_of_range',
  'address_outside_ally_zones',
  'ally_unavailable',
  'selection_invalid',
  'health_consent_required',
  'terms_not_accepted',
  // Reserva: transiciones
  'invalid_transition',
  'response_deadline_passed',
  'payment_deadline_passed',
  'slot_taken',
  'booking_not_cancellable',
  'refund_not_applicable',
  // Pagos
  'payment_mismatch',
  'invalid_webhook_signature',
  'payment_gateway_failure',
  // Catálogo / precios
  'price_tiers_invalid',
  'price_tier_not_found',
  'package_invalid',
  'package_count_out_of_range',
  // Aliados
  'ally_application_invalid',
  'experience_below_minimum',
  'invalid_clabe',
  'invalid_curp',
  'invalid_rfc',
  // Cuentas
  'invalid_credentials',
  'email_already_registered',
  'weak_password',
  'email_not_verified',
  'validation_failed',
  // Perfil del aliado
  'publish_blocked',
  'availability_invalid',
  // Archivos
  'upload_invalid',
  'upload_failed',
  // Liquidaciones
  'payout_not_due',
  // Dinero y riesgo (F5): retenciones de pago, CLABE bloqueada y reclamaciones con plazos y resultados.
  'payout_on_hold',
  'payout_blocked',
  'clabe_blocked',
  'claim_response_closed',
  'claim_resolution_invalid',
  // Reclamaciones y reseñas
  'claim_window_closed',
  'review_not_allowed',
  'invalid_rating',
  // Operación de reservas (F5): alergias y check-in del aliado
  'allergy_details_invalid',
  'allergies_not_confirmed',
  'check_in_out_of_order',
  'check_in_window_closed',
] as const;

export type ErrorCode = (typeof ERROR_CODES)[number];

/**
 * Error de dominio. Se devuelve como valor dentro de un `Result` para fallos
 * esperados y se lanza únicamente para violaciones de invariantes (bugs).
 */
export class DomainError extends Error {
  readonly code: ErrorCode;
  readonly details: Readonly<Record<string, unknown>>;

  constructor(code: ErrorCode, message?: string, details: Record<string, unknown> = {}) {
    super(message ?? code);
    this.name = 'DomainError';
    this.code = code;
    this.details = details;
  }
}

/** Violación de una invariante: indica un error de programación, no un caso de negocio. */
export class InvariantError extends DomainError {
  constructor(message: string, details: Record<string, unknown> = {}) {
    super('invariant_violation', message, details);
    this.name = 'InvariantError';
  }
}
