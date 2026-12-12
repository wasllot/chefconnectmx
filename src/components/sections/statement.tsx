import { clsx } from 'clsx';
import { Reveal, RevealWords } from '@/components/site/reveal';
import { Arrow, SmartLink } from '@/components/site/smart-link';
import { ui } from '@/components/ui';
import { Section, revealOf, type SectionStyle } from './section';
import type { CtaLink, Figure } from './types';

export interface StatementProps extends SectionStyle {
  /** Etiqueta de la columna de índice ("Nuestra propuesta"). */
  readonly label?: string;
  readonly index?: string;
  /** Declaración en tipografía grande; las palabras se encienden en cascada al entrar en vista. */
  readonly text: string;
  /** Cifras en la columna derecha. SOLO datos reales (reglas de negocio, conteos del catálogo). */
  readonly figures?: readonly Figure[];
  readonly cta?: CtaLink;
}

/**
 * Declaración de marca (02 §6.6, sección 2): texto grande a la izquierda (cols. 2–8) y, para que la pantalla no quede
 * vacía, cifras con numerales grandes y filetes en cols. 9–12. Tres capas: índice + texto + datos.
 */
export function Statement({
  label,
  index,
  text,
  figures = [],
  cta,
  background = 'cream',
  spacing = 'm',
  animation = 'slide',
  id,
  ruleTop,
}: StatementProps) {
  const reveal = revealOf(animation);
  const animate = reveal !== 'none';
  return (
    <Section background={background} spacing={spacing} id={id} ruleTop={ruleTop}>
      <div className="page-grid gap-y-10">
        <Reveal
          variant={animate ? 'fade' : 'none'}
          className="flex items-baseline gap-3 lg:col-span-1 lg:flex-col lg:gap-2"
        >
          {index && <span className="numeral text-xl text-(--tone-accent)">{index}</span>}
          {label && <span className="label text-(--tone-accent)">{label}</span>}
        </Reveal>
        <div
          className={clsx(
            'lg:col-start-2',
            figures.length > 0 ? 'lg:col-span-7' : 'lg:col-span-10',
          )}
        >
          <RevealWords
            text={text}
            animate={animate}
            className="font-display text-[clamp(1.5rem,0.95rem+2.1vw,3rem)] leading-[1.22] font-light tracking-[-0.015em]"
          />
          {cta && (
            <Reveal variant={reveal} className="mt-10">
              <SmartLink href={cta.href} className={`${ui.linkDraw} min-h-11`}>
                {cta.label}
                <Arrow />
              </SmartLink>
            </Reveal>
          )}
        </div>
        {figures.length > 0 && (
          <dl className="lg:col-span-3 lg:col-start-10">
            {figures.map((figure, i) => (
              <Reveal
                key={figure.label}
                variant={reveal}
                index={i}
                className="flex flex-col border-t border-(--tone-line) pt-5 pb-6"
              >
                <dt className="order-2 mt-2 text-sm text-(--tone-muted)">{figure.label}</dt>
                <dd className="numeral order-1 text-display-m text-(--tone-accent)">
                  {figure.value}
                </dd>
              </Reveal>
            ))}
          </dl>
        )}
      </div>
    </Section>
  );
}
