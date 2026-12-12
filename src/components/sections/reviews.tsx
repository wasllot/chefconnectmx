import { useTranslations } from 'next-intl';
import { StarRating } from '@/components/star-rating';
import { Reveal } from '@/components/site/reveal';
import { Section, revealOf, type SectionStyle } from './section';
import { SectionHeading } from './section-heading';
import { Trust } from './trust';
import type { CtaLink, ReviewItem, TitledItem } from './types';

export interface ReviewsProps extends SectionStyle {
  readonly label?: string;
  readonly index?: string;
  readonly title: string;
  readonly intro?: string;
  /** Solo reseñas reales (bloque dinámico). Nunca se inventan. */
  readonly reviews: readonly ReviewItem[];
  /** Estado vacío: si no hay reseñas se muestran estas garantías en su lugar (02 §6.6). */
  readonly empty: {
    readonly title: string;
    readonly intro?: string;
    readonly items: readonly TitledItem[];
    readonly cta?: CtaLink;
  };
}

/**
 * Reseñas (02 §6.6, sección 9): lista con filetes; cada fila lleva el nombre en grande, la valoración y la cita. La cita
 * siempre es visible (sin contenido que dependa del cursor). Sin reseñas, la sección se convierte en el bloque de
 * garantías: nunca un hueco ni testimonios de relleno.
 */
export function Reviews({
  label,
  index,
  title,
  intro,
  reviews,
  empty,
  background = 'cream',
  spacing = 'm',
  animation = 'slide',
  id,
  ruleTop,
}: ReviewsProps) {
  const t = useTranslations('sections.reviews');
  const reveal = revealOf(animation);

  if (reviews.length === 0) {
    return (
      <Trust
        label={label}
        index={index}
        title={empty.title}
        intro={empty.intro}
        items={empty.items}
        cta={empty.cta}
        background={background}
        spacing={spacing}
        animation={animation}
        id={id}
        ruleTop={ruleTop}
      />
    );
  }

  return (
    <Section background={background} spacing={spacing} id={id} ruleTop={ruleTop}>
      <div className="page-grid">
        <SectionHeading index={index} label={label} title={title} intro={intro} reveal={reveal} />
      </div>
      <div className="page-grid mt-(--section-y-s)">
        <ul className="lg:col-span-11 lg:col-start-2">
          {reviews.map((review, i) => (
            <Reveal
              as="li"
              key={`${review.author}-${i}`}
              variant={reveal}
              index={i % 3}
              className="grid gap-x-(--grid-gap) gap-y-4 border-t border-(--tone-line) py-8 last:border-b lg:grid-cols-11"
            >
              <div className="lg:col-span-4">
                <p className="font-display text-display-m font-light">{review.author}</p>
                {review.context && (
                  <p className="mt-2 text-sm text-(--tone-muted)">{review.context}</p>
                )}
              </div>
              <figure className="lg:col-span-6 lg:col-start-6">
                <StarRating value={review.rating} label={t('stars', { count: review.rating })} />
                <blockquote className="mt-3 text-lead">{review.text}</blockquote>
              </figure>
            </Reveal>
          ))}
        </ul>
      </div>
    </Section>
  );
}
