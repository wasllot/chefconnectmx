import type { Money } from '../shared/money';
import type { AllyType } from '../ally/ally-type';

/**
 * Rango sugerido por ChefConnectMX para un tipo de aliado y de paquete.
 * Es solo una referencia: nunca impide publicar otro precio (RF-05).
 */
export interface PriceGuideline {
  readonly allyType: AllyType;
  readonly packageKind: string;
  readonly suggestedMin: Money;
  readonly suggestedMax: Money;
}
