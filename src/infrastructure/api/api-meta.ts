import type { Logger } from '@/application/ports/system';
import {
  createBusinessRules,
  DEFAULT_BUSINESS_RULES,
  type BusinessRules,
} from '@/domain/rules/business-rules';
import { ApiError, type ApiClient } from './api-client';

/** Lo que el front necesita de la configuración del back-end (`GET /meta`). */
export interface ApiMeta {
  readonly rules: BusinessRules;
  readonly termsVersion: string;
  readonly privacyVersion: string;
  readonly supportEmail: string;
  readonly whatsappNumber: string | null;
  /** Base de las URL de las fotos públicas: `{mediaBaseUrl}/{ruta}`. */
  readonly mediaBaseUrl: string;
}

interface MetaDto {
  readonly rules?: Partial<BusinessRules>;
  readonly termsVersion?: string;
  readonly privacyVersion?: string;
  readonly supportEmail?: string;
  readonly whatsappNumber?: string | null;
  readonly mediaBaseUrl?: string;
}

export interface MetaProviderOptions {
  readonly client: ApiClient;
  /** Valores de reserva (reglas por defecto + lo que diga el entorno del front) si la API no contesta. */
  readonly fallback: Omit<ApiMeta, 'rules'>;
  /**
   * `true` (solo fuera de producción): si `/meta` falla y no hay un valor anterior, se usan los valores de reserva
   * en vez de romper la página. En producción un fallo se propaga: mostrar reglas de negocio inventadas es peor.
   */
  readonly allowFallback: boolean;
  readonly now?: () => number;
  /** Vigencia de lo leído. */
  readonly ttlMs?: number;
  /** Espera antes de reintentar tras un fallo. */
  readonly retryMs?: number;
  readonly logger?: Logger;
}

const FIVE_MINUTES_MS = 5 * 60_000;
const RETRY_MS = 15_000;

const nonEmpty = (value: unknown): value is string => typeof value === 'string' && value !== '';

/** Reglas de negocio y datos públicos de la API, en memoria durante unos minutos (varias llamadas por página). */
export class MetaProvider {
  private current: { readonly meta: ApiMeta; readonly expiresAt: number } | null = null;
  private inflight: Promise<ApiMeta> | null = null;
  private readonly now: () => number;
  private readonly ttlMs: number;
  private readonly retryMs: number;

  constructor(private readonly options: MetaProviderOptions) {
    this.now = options.now ?? Date.now;
    this.ttlMs = options.ttlMs ?? FIVE_MINUTES_MS;
    this.retryMs = options.retryMs ?? RETRY_MS;
  }

  async get(): Promise<ApiMeta> {
    if (this.current && this.now() < this.current.expiresAt) return this.current.meta;
    this.inflight ??= this.refresh().finally(() => {
      this.inflight = null;
    });
    return this.inflight;
  }

  private async refresh(): Promise<ApiMeta> {
    const { client, fallback, allowFallback, logger } = this.options;
    try {
      const dto = await client.read<MetaDto>('/meta', { auth: 'none' });
      if (!dto || typeof dto !== 'object') {
        throw new ApiError('invalid_response', 'GET /meta: respuesta vacía');
      }
      const meta: ApiMeta = {
        // Se completan con los valores por defecto las reglas que una versión más vieja de la API no mande.
        rules: createBusinessRules(dto.rules ?? {}),
        termsVersion: nonEmpty(dto.termsVersion) ? dto.termsVersion : fallback.termsVersion,
        privacyVersion: nonEmpty(dto.privacyVersion) ? dto.privacyVersion : fallback.privacyVersion,
        supportEmail: nonEmpty(dto.supportEmail) ? dto.supportEmail : fallback.supportEmail,
        whatsappNumber: dto.whatsappNumber ?? fallback.whatsappNumber,
        mediaBaseUrl: nonEmpty(dto.mediaBaseUrl)
          ? dto.mediaBaseUrl.replace(/\/+$/, '')
          : fallback.mediaBaseUrl,
      };
      this.current = { meta, expiresAt: this.now() + this.ttlMs };
      return meta;
    } catch (error) {
      const reason = error instanceof Error ? error.message : String(error);
      // Con un valor anterior se sigue sirviendo (aunque venza): es mejor que las reglas cambien tarde que romper.
      if (this.current) {
        logger?.warn('No se pudo refrescar /meta; se conserva el valor anterior', {
          error: reason,
        });
        this.current = { meta: this.current.meta, expiresAt: this.now() + this.retryMs };
        return this.current.meta;
      }
      if (allowFallback) {
        logger?.warn('No se pudo leer /meta; se usan las reglas por defecto (solo desarrollo)', {
          error: reason,
        });
        const meta: ApiMeta = { rules: DEFAULT_BUSINESS_RULES, ...fallback };
        this.current = { meta, expiresAt: this.now() + this.retryMs };
        return meta;
      }
      throw error;
    }
  }
}
