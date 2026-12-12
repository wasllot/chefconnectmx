import { z } from 'zod';
import type { CmsBlockData, CmsContent, CmsPuckData } from '@/application/read-models/cms';
import { BLOCK_TYPES, CMS_LIMITS, CONTENT_SCHEMA, PUCK_VERSION } from './catalog';
import { BLOCK_SCHEMAS, isBlockType } from './blocks';

/**
 * Sobre del contenido (API-CMS §1.2) y su validación en el BFF: forma del sobre, tipos del catálogo, props de cada bloque
 * (zod), número de bloques y tamaño. La API vuelve a validar todo (defensa en profundidad).
 */

export interface ContentIssue {
  /** Ruta dentro del sobre (`puck.content[2].props.primaryCta.href`). */
  readonly path: string;
  readonly message: string;
  /** Tipo del bloque afectado (para mostrarlo en el editor). */
  readonly blockType?: string;
}

const jsonRecord = z.record(z.string(), z.unknown());

const blockShape = z.object({
  type: z.string().refine((type) => BLOCK_TYPES.includes(type), { message: 'type_not_allowed' }),
  props: jsonRecord,
});

const envelopeShape = z.strictObject({
  schema: z.literal(CONTENT_SCHEMA),
  puck: z.strictObject({
    root: z.object({ props: jsonRecord.optional() }).loose(),
    content: z.array(blockShape),
    zones: z.record(z.string(), z.array(blockShape)).optional(),
  }),
  editor: z.object({ puck: z.string().max(40) }),
});

const pathOf = (segments: readonly PropertyKey[]): string =>
  segments.reduce<string>(
    (acc, segment) =>
      typeof segment === 'number'
        ? `${acc}[${segment}]`
        : `${acc}${acc ? '.' : ''}${String(segment)}`,
    '',
  );

/** Sobre a partir del `Data` de Puck. */
export function toEnvelope(puck: CmsPuckData): CmsContent {
  return { schema: CONTENT_SCHEMA, puck, editor: { puck: PUCK_VERSION } };
}

/** Página vacía con su título (la versión 1 de una página nueva puede venir sin `puck`). */
export function emptyPuckData(title = ''): CmsPuckData {
  return { root: { props: { title } }, content: [], zones: {} };
}

/** El `Data` de Puck guardado en una versión, o uno vacío si la versión no lo trae. */
export function puckDataOf(content: unknown, title = ''): CmsPuckData {
  const parsed = envelopeShape.shape.puck.safeParse(
    typeof content === 'object' && content !== null ? (content as { puck?: unknown }).puck : null,
  );
  return parsed.success ? (parsed.data as unknown as CmsPuckData) : emptyPuckData(title);
}

export type ContentCheck =
  | { readonly ok: true; readonly content: CmsContent }
  | { readonly ok: false; readonly issues: readonly ContentIssue[] };

/** Valida un sobre completo antes de mandarlo a la API. Hasta 20 problemas, como la API. */
export function checkContent(raw: unknown): ContentCheck {
  const envelope = envelopeShape.safeParse(raw);
  if (!envelope.success) {
    return {
      ok: false,
      issues: envelope.error.issues.slice(0, 20).map((issue) => ({
        path: pathOf(issue.path),
        message: issue.message,
      })),
    };
  }

  const issues: ContentIssue[] = [];
  const { content, zones = {} } = envelope.data.puck;
  const lists: Array<[string, readonly z.infer<typeof blockShape>[]]> = [
    ['puck.content', content],
    ...Object.entries(zones).map(
      ([zone, list]) => [`puck.zones.${zone}`, list] as [string, typeof list],
    ),
  ];
  let nodes = 0;
  for (const [base, list] of lists) {
    list.forEach((block, index) => {
      nodes += 1;
      if (!isBlockType(block.type)) return;
      const parsed = BLOCK_SCHEMAS[block.type].safeParse(block.props);
      if (parsed.success) return;
      for (const issue of parsed.error.issues) {
        issues.push({
          path: `${base}[${index}].props${issue.path.length ? '.' : ''}${pathOf(issue.path)}`,
          message: issue.message,
          blockType: block.type,
        });
      }
    });
  }
  if (nodes > CMS_LIMITS.maxNodes) {
    issues.push({ path: 'puck', message: 'too_many_blocks' });
  }
  const bytes = new TextEncoder().encode(JSON.stringify(raw)).length;
  if (bytes > CMS_LIMITS.maxBytes) issues.push({ path: '', message: 'too_large' });

  if (issues.length > 0) return { ok: false, issues: issues.slice(0, 20) };
  return { ok: true, content: envelope.data as unknown as CmsContent };
}

/** Bloques del contenido en orden (contenido y zonas). */
export function blocksOf(puck: CmsPuckData): readonly CmsBlockData[] {
  return [...puck.content, ...Object.values(puck.zones ?? {}).flat()];
}
