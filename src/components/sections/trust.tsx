import { clsx } from 'clsx';
import { LineIcon } from '@/components/site/icons';
import { Reveal } from '@/components/site/reveal';
import { Arrow, SmartLink } from '@/components/site/smart-link';
import { ui } from '@/components/ui';
import { Section, revealOf, type SectionStyle } from './section';
import { SectionHeading } from './section-heading';
import type { CtaLink, TitledItem } from './types';

export interface TrustProps extends SectionStyle {
  readonly label?: string;
  readonly index?: string;
  readonly title: string;
  readonly intro?: string;
  /** 3 o 4 pilares (verificación, precio fijo, pago seguro, cancelación…). Solo promesas que la app cumple. */
  readonly items: readonly TitledItem[];
  readonly cta?: CtaLink;
  /** Nota al pie (p. ej. "Texto en revisión legal"). */
  readonly note?: string;
}

const COLUMNS = { 2: 'lg:grid-cols-2', 3: 'lg:grid-cols-3', 4: 'lg:grid-cols-4' } as const;
/** Cada pilar repite el fondo de la sección; el hueco de 1 px entre pilares deja ver el filete. */
const FILL = {
  night: 'bg-night',
  charcoal: 'bg-charcoal',
  graphite: 'bg-graphite',
  cream: 'bg-cream',
  bone: 'bg-bone',
} as const;

/**
 * Garantías / confianza (02 §6.6, sección 8; P-02/P-03): 3–4 pilares separados por filetes con numeral, icono de línea,
 * título y texto. La confianza es tipografía de primer nivel, no letra pequeña.
 */
export function Trust({
  label,
  index,
  title,
  intro,
  items,
  cta,
  note,
  background = 'bone',
  spacing = 'm',
  animation = 'slide',
  id,
  ruleTop,
}: TrustProps) {
  const reveal = revealOf(animation);
  const count = Math.min(Math.max(items.length, 2), 4) as 2 | 3 | 4;
  return (
    <Section background={background} spacing={spacing} id={id} ruleTop={ruleTop}>
      <div className="page-grid">
        <SectionHeading index={index} label={label} title={title} intro={intro} reveal={reveal} />
      </div>
      <div className="page-wrap mt-(--section-y-s)">
        <ul
          className={clsx(
            'grid gap-px overflow-hidden border-y border-(--tone-line) bg-(--tone-line) sm:grid-cols-2',
            COLUMNS[count],
          )}
        >
          {items.map((item, i) => (
            <Reveal
              as="li"
              key={item.title}
              variant={reveal}
              index={i}
              className={clsx('flex flex-col py-8 sm:px-6 lg:py-10', FILL[background])}
            >
              <div className="flex items-center justify-between gap-4 text-(--tone-accent)">
                <span className="numeral text-lg">{String(i + 1).padStart(2, '0')}</span>
                {item.icon && <LineIcon name={item.icon} />}
              </div>
              <h3 className="mt-8 text-title">{item.title}</h3>
              <p className="mt-3 flex-1 text-(--tone-muted)">{item.text}</p>
              {item.link && (
                <SmartLink href={item.link.href} className={`${ui.linkDraw} mt-6 min-h-11 text-sm`}>
                  {item.link.label}
                  <Arrow />
                </SmartLink>
              )}
            </Reveal>
          ))}
        </ul>
        {(cta || note) && (
          <Reveal
            variant={reveal}
            className="mt-8 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between"
          >
            {note && <p className="text-xs text-(--tone-muted)">{note}</p>}
            {cta && (
              <SmartLink href={cta.href} className={ui.pillOutline}>
                {cta.label}
                <Arrow />
              </SmartLink>
            )}
          </Reveal>
        )}
      </div>
    </Section>
  );
}
