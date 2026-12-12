/** Situaciones que requieren revisión manual del administrador (hay dinero que no cuadra). */
export type PaymentAnomaly =
  'reference_mismatch' | 'amount_mismatch' | 'booking_not_payable' | 'duplicate_payment';
