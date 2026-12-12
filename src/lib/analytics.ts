/**
 * Eventos de conversión medidos (spec: ver perfil, iniciar reserva, iniciar pago, pago exitoso, solicitud de aliado
 * enviada y clic en WhatsApp). Cada uno se traduce al evento equivalente de GA4, Meta Pixel y Google Ads.
 * Solo se envía algo si la persona aceptó las cookies de analítica.
 */
export type AnalyticsEvent =
  | 'view_profile'
  | 'begin_booking'
  | 'begin_payment'
  | 'purchase'
  | 'ally_application_submitted'
  | 'whatsapp_click';

export type Consent = 'granted' | 'denied' | null;

export const CONSENT_KEY = 'cc-consent';
export const CONSENT_EVENT = 'cc-consent-change';

export function readConsent(): Consent {
  try {
    const value = window.localStorage.getItem(CONSENT_KEY);
    return value === 'granted' || value === 'denied' ? value : null;
  } catch {
    return null; // almacenamiento bloqueado: se trata como "sin decisión" (no se rastrea)
  }
}

/** Evento de GA4 que corresponde a cada evento propio. */
export const GA_EVENT_NAME: Record<AnalyticsEvent, string> = {
  view_profile: 'view_item',
  begin_booking: 'begin_booking',
  begin_payment: 'begin_checkout',
  purchase: 'purchase',
  ally_application_submitted: 'generate_lead',
  whatsapp_click: 'contact',
};

/** Evento estándar de Meta Pixel que corresponde a cada evento propio. */
export const META_EVENT_NAME: Record<AnalyticsEvent, string> = {
  view_profile: 'ViewContent',
  begin_booking: 'InitiateCheckout',
  begin_payment: 'AddPaymentInfo',
  purchase: 'Purchase',
  ally_application_submitted: 'Lead',
  whatsapp_click: 'Contact',
};

type Params = Readonly<Record<string, string | number>>;

declare global {
  interface Window {
    gtag?: (...args: unknown[]) => void;
    fbq?: (...args: unknown[]) => void;
  }
}

/** Registra un evento (sin efecto si no hay consentimiento o si no hay etiquetas configuradas). */
export function track(name: AnalyticsEvent, params: Params = {}): void {
  if (typeof window === 'undefined' || readConsent() !== 'granted') return;

  window.gtag?.('event', GA_EVENT_NAME[name], params);
  window.fbq?.('track', META_EVENT_NAME[name], metaParams(params));

  const label = process.env.NEXT_PUBLIC_GOOGLE_ADS_PURCHASE_TARGET;
  if (name === 'purchase' && label) {
    window.gtag?.('event', 'conversion', {
      send_to: label,
      value: params['value'],
      currency: params['currency'],
      transaction_id: params['transaction_id'],
    });
  }
}

/** Meta usa `value`/`currency`; el resto de nuestros parámetros no le aporta nada. */
function metaParams(params: Params): Record<string, string | number> {
  const { value, currency } = params;
  return value !== undefined && currency !== undefined ? { value, currency } : {};
}
