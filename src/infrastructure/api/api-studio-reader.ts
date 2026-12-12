import type { StudioView } from '@/application/ports/studio';
import type { StudioReader } from '@/application/read-models/studio';
import type { StudioReadiness } from '@/application/use-cases';
import type { UserId } from '@/domain/shared/types';
import type { ApiClient } from './api-client';
import { reviveStudioView, type Json } from './revive';

/** `GET /ally/studio`: el panel de quien pregunta y su lista de verificación para publicar. */
interface StudioDto {
  readonly studio: Json<StudioView> | null;
  readonly readiness: StudioReadiness | null;
}

/** Panel del aliado vía API. La persona sale del token: `userId` solo existía para la consulta SQL. */
export class ApiStudioReader implements StudioReader {
  constructor(private readonly client: ApiClient) {}

  async getByUserId(userId: UserId): Promise<StudioView | null> {
    return (await this.getWithReadiness(userId))?.view ?? null;
  }

  async getWithReadiness(
    _userId: UserId,
  ): Promise<{ readonly view: StudioView; readonly readiness: StudioReadiness } | null> {
    const data = await this.client.readOrNull<StudioDto>('/ally/studio');
    if (!data?.studio) return null;
    const view = reviveStudioView(data.studio);
    // La API calcula la lista con las mismas reglas que al publicar; si no la manda, se asume "no lista".
    return {
      view,
      readiness: data.readiness ?? { issues: [], invalidPackages: [], ready: false },
    };
  }
}
