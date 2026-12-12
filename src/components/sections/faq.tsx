import { clsx } from 'clsx';
import { Reveal } from '@/components/site/reveal';
import { Arrow, SmartLink } from '@/components/site/smart-link';
import { ui } from '@/components/ui';
import { jsonLd } from '@/web/site';
import { Section, revealOf, type SectionStyle } from './section';
import { SectionHeading } from './section-heading';
import type { CtaLink, FaqItem } from './types';

export interface FaqProps extends SectionStyle {
  readonly label?: string;
  readonly index?: string;
  readonly title: string;
  readonly intro?: string;
  readonly items: readonly FaqItem[];
  readonly cta?: CtaLink;
  /** `split`: título a la izquierda y acordeón en cols. 6–12. `stacked`: título arriba y acordeón ancho. */
  readonly layout?: 'split' | 'stacked';
  /** Emite datos estructurados `FAQPage` (sin prometer resultado enriquecido). Solo una vez por página. */
  readonly schema?: boolean;
  /** Nombre del grupo de acordeón: con nombre, abrir una pregunta cierra la anterior. */
  readonly group?: string;
}

/**
 * Preguntas frecuentes (P-04): acordeón nativo (`<details>`/`<summary>`): accesible con teclado y lector de pantalla
 * sin JavaScript, con el estado abierto/cerrado anunciado por el navegador. La respuesta aparece con un fundido corto.
 */
export function Faq({
  label,
  index,
  title,
  intro,
  items,
  cta,
  layout = 'split',
  schema = false,
  group,
  background = 'cream',
  spacing = 'm',
  animation = 'slide',
  id,
  ruleTop,
}: FaqProps) {
  const reveal = revealOf(animation);
  if (items.length === 0) return null;
  const split = layout === 'split';

  return (
    <Section background={background} spacing={spacing} id={id} ruleTop={ruleTop}>
      {schema && (
        <script
          type="application/ld+json"
          dangerouslySetInnerHTML={{
            __html: jsonLd({
              '@context': 'https://schema.org',
              '@type': 'FAQPage',
              mainEntity: items.map((item) => ({
                '@type': 'Question',
                name: item.question,
                acceptedAnswer: { '@type': 'Answer', text: item.answer },
              })),
            }),
          }}
        />
      )}
      <div className="page-grid items-start gap-y-10">
        {split ? (
          <div className="grid grid-cols-subgrid gap-y-6 lg:sticky lg:top-[calc(var(--header-h)+2rem)] lg:col-span-4 lg:col-start-1">
            <SectionHeading
              index={index}
              label={label}
              title={title}
              intro={intro}
              reveal={reveal}
              size="m"
              rule={false}
              className="lg:[&>div:last-child]:col-span-3"
            />
            {cta && (
              <Reveal variant={reveal} className="lg:col-span-3 lg:col-start-2">
                <SmartLink href={cta.href} className={`${ui.linkDraw} min-h-11`}>
                  {cta.label}
                  <Arrow />
                </SmartLink>
              </Reveal>
            )}
          </div>
        ) : (
          <SectionHeading index={index} label={label} title={title} intro={intro} reveal={reveal} />
        )}

        <div
          className={clsx(split ? 'lg:col-span-7 lg:col-start-6' : 'lg:col-span-10 lg:col-start-2')}
        >
          {items.map((item, i) => (
            <Reveal key={item.question} variant={reveal} index={Math.min(i, 5)}>
              <details
                name={group}
                className="accordion group border-t border-(--tone-line) last-of-type:border-b"
              >
                <summary className="flex min-h-11 items-start justify-between gap-6 py-5 text-left">
                  <span className="text-title font-semibold transition-colors duration-300 group-hover:text-(--tone-accent)">
                    {item.question}
                  </span>
                  <span
                    aria-hidden="true"
                    className="accordion-icon relative mt-1.5 inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-full border border-(--tone-line-strong)"
                  >
                    <span className="absolute h-px w-2.5 bg-current" />
                    <span className="absolute h-2.5 w-px bg-current" />
                  </span>
                </summary>
                <div className="accordion-body measure space-y-3 pr-10 pb-6 text-(--tone-muted)">
                  {item.content ??
                    item.answer.split(/\n{2,}/).map((paragraph, p) => <p key={p}>{paragraph}</p>)}
                </div>
              </details>
            </Reveal>
          ))}
          {!split && cta && (
            <Reveal variant={reveal} className="mt-10">
              <SmartLink href={cta.href} className={`${ui.linkDraw} min-h-11`}>
                {cta.label}
                <Arrow />
              </SmartLink>
            </Reveal>
          )}
        </div>
      </div>
    </Section>
  );
}
