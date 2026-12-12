import type { CmsPageStatus } from '@/application/read-models/cms';
import type { BadgeTone } from '@/components/ui/badge';

/** Tono de la insignia de cada estado de página (listado y editor). */
export const STATUS_TONES: Readonly<Record<CmsPageStatus, BadgeTone>> = {
  draft: 'neutral',
  published: 'success',
  scheduled: 'info',
  archived: 'dark',
};
