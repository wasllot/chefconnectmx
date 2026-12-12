import type { UserId } from '@/domain/shared/types';
import type { StudioView } from '../ports/studio';
import type { StudioReadiness } from '../use-cases';

/** Lado de lectura del panel del aliado. */
export interface StudioReader {
  getByUserId(userId: UserId): Promise<StudioView | null>;
  /**
   * El panel junto con la lista de verificación para publicar: la calcula la API (`GET /ally/studio`), de modo que las
   * reglas no se duplican en el front.
   */
  getWithReadiness(
    userId: UserId,
  ): Promise<{ readonly view: StudioView; readonly readiness: StudioReadiness } | null>;
}
