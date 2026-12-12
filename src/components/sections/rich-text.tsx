import { Reveal, RevealText } from '@/components/site/reveal';
import { Section, WIDTH_COLUMNS, revealOf, type SectionStyle } from './section';

/** Bloque de texto enriquecido (estructurado: sin HTML libre). */
export type RichBlock =
  | { readonly type: 'paragraph'; readonly text: string }
  | { readonly type: 'heading'; readonly text: string }
  | { readonly type: 'list'; readonly items: readonly string[]; readonly ordered?: boolean }
  | { readonly type: 'quote'; readonly text: string; readonly cite?: string }
  | { readonly type: 'note'; readonly text: string };

export interface RichTextProps extends SectionStyle {
  readonly label?: string;
  readonly title?: string;
  readonly blocks: readonly RichBlock[];
}

/**
 * Texto enriquecido (párrafos, subtítulos, listas, citas y notas) con medida de lectura ≤ 64 caracteres. El contenido es
 * estructurado: el builder convierte su editor a estos bloques, así nunca se pinta HTML sin sanear. Etiqueta en la
 * columna de índice para que la izquierda no quede vacía.
 */
export function RichText({
  label,
  title,
  blocks,
  background = 'cream',
  spacing = 'm',
  width = 'text',
  animation = 'slide',
  id,
  ruleTop,
}: RichTextProps) {
  const reveal = revealOf(animation);
  return (
    <Section background={background} spacing={spacing} id={id} ruleTop={ruleTop}>
      <div className="page-grid gap-y-6">
        {label && (
          <Reveal variant={reveal === 'none' ? 'none' : 'fade'} className="lg:col-span-1">
            <p className="label pt-2 text-(--tone-accent)">{label}</p>
          </Reveal>
        )}
        <div className={WIDTH_COLUMNS[width === 'bleed' ? 'wide' : width]}>
          {title && (
            <RevealText
              text={title}
              animate={reveal !== 'none'}
              className="mb-8 font-display text-display-m font-light"
            />
          )}
          <div className="measure space-y-5">
            {blocks.map((block, index) => (
              <Reveal key={index} variant={reveal} index={Math.min(index, 4)}>
                <RichBlockView block={block} />
              </Reveal>
            ))}
          </div>
        </div>
      </div>
    </Section>
  );
}

function RichBlockView({ block }: { block: RichBlock }) {
  switch (block.type) {
    case 'paragraph':
      return <p className="text-(--tone-muted) [&:first-child]:text-lead">{block.text}</p>;
    case 'heading':
      return <h3 className="pt-4 text-title font-semibold">{block.text}</h3>;
    case 'list': {
      const Tag = block.ordered ? 'ol' : 'ul';
      return (
        <Tag className="border-t border-(--tone-line)">
          {block.items.map((item, index) => (
            <li key={index} className="flex gap-4 border-b border-(--tone-line) py-3 text-sm">
              <span className="numeral pt-0.5 text-(--tone-accent)" aria-hidden="true">
                {block.ordered ? String(index + 1).padStart(2, '0') : '—'}
              </span>
              <span>{item}</span>
            </li>
          ))}
        </Tag>
      );
    }
    case 'quote':
      return (
        <figure className="border-l border-(--tone-accent) py-1 pl-6">
          <blockquote className="font-display text-title font-light">{block.text}</blockquote>
          {block.cite && (
            <figcaption className="mt-3 text-sm text-(--tone-muted)">— {block.cite}</figcaption>
          )}
        </figure>
      );
    case 'note':
      return (
        <p className="border-l-2 border-(--tone-accent) pl-4 text-sm text-(--tone-muted)">
          {block.text}
        </p>
      );
  }
}
