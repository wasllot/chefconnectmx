import { clsx } from 'clsx';
import type { ReactNode } from 'react';
import type { CmsBlockData } from '@/application/read-models/cms';
import {
  Cards,
  Cta,
  Divider,
  EditorialHero,
  Faq,
  FeaturedAllies,
  Gallery,
  Hero,
  ImageBand,
  Occasions,
  Reviews,
  Section,
  Statement,
  Steps,
  TextImage,
  Trust,
  Zones,
  type CtaLink,
  type ImageRef,
  type TitledItem,
} from '@/components/sections';
import { Embed } from '@/components/sections/embed';
import { Reveal, RevealText } from '@/components/site/reveal';
import { WIDTH_COLUMNS, revealOf, type SectionStyle } from '@/components/sections/section';
import {
  isBlockType,
  readBlockProps,
  type BlockProps,
  type CmsBlockType,
  type CmsLink,
} from '@/web/cms/blocks';
import { cleanAnchor, isEmbedAllowed, sectionHref } from '@/web/cms/paths';
import { htmlToText } from '@/web/cms/sanitize';
import { allyQueryKey, type BlockContext } from './context';
import { resolveImage } from './media';
import { CmsProse } from './prose';

/**
 * Vistas de los 18 bloques del builder. Cada una **envuelve** una sección del sistema de diseño (F1), así una página
 * editada se ve idéntica a las páginas en código. Son síncronas y sin estado: las usan el render público (servidor, con
 * los datos dinámicos ya resueltos) y el lienzo de Puck (cliente).
 */

const txt = (value: string | undefined | null): string | undefined => {
  const trimmed = value?.trim();
  return trimmed ? trimmed : undefined;
};

function cta(link: CmsLink | undefined, ctx: BlockContext): CtaLink | undefined {
  const label = txt(link?.label);
  const href = txt(link?.href);
  return label && href ? { label, href: sectionHref(href, ctx.locale, ctx.siteOrigin) } : undefined;
}

type StyleSource = {
  readonly background?: SectionStyle['background'];
  readonly spacing?: SectionStyle['spacing'];
  readonly animation?: SectionStyle['animation'];
  readonly anchor?: string;
  readonly ruleTop?: boolean;
};

const sectionStyle = (props: StyleSource): SectionStyle => ({
  ...(props.background ? { background: props.background } : {}),
  ...(props.spacing ? { spacing: props.spacing } : {}),
  ...(props.animation ? { animation: props.animation } : {}),
  ...(cleanAnchor(props.anchor) ? { id: cleanAnchor(props.anchor)! } : {}),
  ...(props.ruleTop ? { ruleTop: true } : {}),
});

type ItemSource = {
  readonly title?: string;
  readonly text?: string;
  readonly icon?: TitledItem['icon'] | null;
  readonly image?: Parameters<typeof resolveImage>[0];
  readonly link?: CmsLink;
};

function titledItems(
  items: readonly ItemSource[] | undefined,
  ctx: BlockContext,
  size: 'large' | 'medium' = 'medium',
): TitledItem[] {
  return (items ?? [])
    .filter((item) => txt(item.title))
    .map((item) => {
      const image = item.image ? resolveImage(item.image, ctx, size) : undefined;
      const link = cta(item.link, ctx);
      return {
        title: item.title!.trim(),
        text: item.text?.trim() ?? '',
        ...(item.icon ? { icon: item.icon } : {}),
        ...(image !== undefined ? { image } : {}),
        ...(link ? { link } : {}),
      };
    });
}

/** Aviso del lienzo del editor donde el sitio público no pintaría nada (bloque vacío, sin datos, URL no permitida). */
function Notice({ ctx, type, message }: { ctx: BlockContext; type: string; message?: string }) {
  if (!ctx.editing) return null;
  return (
    <div className="tone-light bg-bone px-(--page-margin) py-10">
      <p className="mx-auto max-w-(--page-max) rounded-lg border border-dashed border-(--tone-line-strong) px-5 py-6 text-sm text-(--tone-muted)">
        <strong className="mr-2 text-(--tone-fg)">{type}</strong>
        {message ?? ctx.notices?.empty}
      </p>
    </div>
  );
}

// ---- Vistas ---------------------------------------------------------------------------------------------------------

type ViewProps<T extends CmsBlockType> = {
  readonly props: BlockProps<T>;
  readonly ctx: BlockContext;
};

function HeroView({ props, ctx }: ViewProps<'Hero'>) {
  const facts = (props.facts ?? []).flatMap((fact) => txt(fact.text) ?? []);
  const primary = cta(props.primaryCta, ctx);
  const secondary = cta(props.secondaryCta, ctx);
  const subtitle = txt(props.subtitle);
  const eyebrow = txt(props.eyebrow);
  const zonesLabel = txt(props.zonesLabel);
  return (
    <Hero
      title={props.title ?? ''}
      image={resolveImage(props.image ?? undefined, ctx, 'full')}
      facts={facts}
      zones={props.showZones ? ctx.data.zones : []}
      scrub={ctx.editing ? false : props.scrub !== false}
      {...(eyebrow ? { eyebrow } : {})}
      {...(subtitle ? { subtitle } : {})}
      {...(primary ? { primaryCta: primary } : {})}
      {...(secondary ? { secondaryCta: secondary } : {})}
      {...(zonesLabel ? { zonesLabel } : {})}
    />
  );
}

function EditorialHeroView({ props, ctx }: ViewProps<'EditorialHero'>) {
  const primary = cta(props.primaryCta, ctx);
  const secondary = cta(props.secondaryCta, ctx);
  const label = txt(props.label);
  const intro = txt(props.intro);
  const anchor = cleanAnchor(props.anchor);
  return (
    <EditorialHero
      title={props.title ?? ''}
      background={props.background ?? 'night'}
      imageLayout={props.imageLayout ?? 'arch'}
      image={resolveImage(props.image ?? undefined, ctx, 'large')}
      {...(label ? { label } : {})}
      {...(intro ? { intro } : {})}
      {...(primary ? { primaryCta: primary } : {})}
      {...(secondary ? { secondaryCta: secondary } : {})}
      {...(anchor ? { id: anchor } : {})}
    />
  );
}

function StatementView({ props, ctx }: ViewProps<'Statement'>) {
  const text = txt(props.text);
  if (!text) return <Notice ctx={ctx} type="Statement" />;
  const figures = (props.figures ?? []).flatMap((figure) => {
    const value = txt(figure.value);
    const label = txt(figure.label);
    return value && label ? [{ value, label }] : [];
  });
  const link = cta(props.cta, ctx);
  const label = txt(props.label);
  const index = txt(props.index);
  return (
    <Statement
      text={text}
      figures={figures}
      {...(label ? { label } : {})}
      {...(index ? { index } : {})}
      {...(link ? { cta: link } : {})}
      {...sectionStyle(props)}
    />
  );
}

function TextImageView({ props, ctx }: ViewProps<'TextImage'>) {
  const primary = cta(props.primaryCta, ctx);
  const secondary = cta(props.secondaryCta, ctx);
  const label = txt(props.label);
  const secondaryImage = resolveImage(props.secondaryImage ?? undefined, ctx, 'medium');
  return (
    <TextImage
      title={props.title ?? ''}
      body={props.body ? <CmsProse html={props.body} locale={ctx.locale} /> : undefined}
      bullets={(props.bullets ?? []).flatMap((bullet) => txt(bullet.text) ?? [])}
      image={resolveImage(props.image ?? undefined, ctx, 'large')}
      secondaryImage={secondaryImage}
      imageSide={props.imageSide ?? 'right'}
      ratio={props.ratio ?? '4/5'}
      arch={props.arch ?? false}
      offset={props.offset ?? true}
      {...(label ? { label } : {})}
      {...(primary ? { primaryCta: primary } : {})}
      {...(secondary ? { secondaryCta: secondary } : {})}
      {...sectionStyle(props)}
    />
  );
}

/**
 * Texto enriquecido: mismo marco que `RichText` de F1 (etiqueta en la columna de índice, título y medida de lectura ≤ 64
 * caracteres), con el HTML saneado en lugar de bloques estructurados.
 */
function RichTextView({ props, ctx }: ViewProps<'RichText'>) {
  if (!txt(props.body) && !txt(props.title)) return <Notice ctx={ctx} type="RichText" />;
  const style = sectionStyle(props);
  const reveal = revealOf(style.animation ?? 'slide');
  const width = props.width === 'bleed' ? 'wide' : (props.width ?? 'text');
  const label = txt(props.label);
  const title = txt(props.title);
  return (
    <Section
      background={style.background ?? 'cream'}
      spacing={style.spacing ?? 'm'}
      {...(style.id ? { id: style.id } : {})}
      {...(style.ruleTop ? { ruleTop: true } : {})}
    >
      <div className="page-grid gap-y-6">
        {label && (
          <Reveal variant={reveal === 'none' ? 'none' : 'fade'} className="lg:col-span-1">
            <p className="label pt-2 text-(--tone-accent)">{label}</p>
          </Reveal>
        )}
        <div className={WIDTH_COLUMNS[width]}>
          {title && (
            <RevealText
              text={title}
              animate={reveal !== 'none'}
              className="mb-8 font-display text-display-m font-light"
            />
          )}
          <Reveal variant={reveal}>
            <CmsProse html={props.body ?? ''} locale={ctx.locale} className="measure" />
          </Reveal>
        </div>
      </div>
    </Section>
  );
}

function StepsView({ props, ctx }: ViewProps<'Steps'>) {
  const steps = titledItems(props.steps, ctx, 'large');
  if (steps.length === 0) return <Notice ctx={ctx} type="Steps" />;
  const link = cta(props.cta, ctx);
  const closing = txt(props.closing);
  return (
    <Steps
      title={props.title ?? ''}
      steps={steps}
      layout={props.layout ?? 'sticky'}
      {...headingProps(props)}
      {...(closing ? { closing } : {})}
      {...(link ? { cta: link } : {})}
      {...sectionStyle(props)}
    />
  );
}

function headingProps(props: { label?: string; index?: string; intro?: string }): {
  label?: string;
  index?: string;
  intro?: string;
} {
  const label = txt(props.label);
  const index = txt(props.index);
  const intro = txt(props.intro);
  return {
    ...(label ? { label } : {}),
    ...(index ? { index } : {}),
    ...(intro ? { intro } : {}),
  };
}

function CardsView({ props, ctx }: ViewProps<'Cards'>) {
  const items = titledItems(props.items, ctx, 'medium');
  if (items.length === 0) return <Notice ctx={ctx} type="Cards" />;
  const link = cta(props.cta, ctx);
  const title = txt(props.title);
  const columns =
    props.columns && props.columns !== 'auto' ? (Number(props.columns) as 2 | 3 | 4) : undefined;
  return (
    <Cards
      items={items}
      layout={props.layout ?? 'columns'}
      {...(title ? { title } : {})}
      {...headingProps(props)}
      {...(columns ? { columns } : {})}
      {...(link ? { cta: link } : {})}
      {...sectionStyle(props)}
    />
  );
}

function GalleryView({ props, ctx }: ViewProps<'Gallery'>) {
  const images = (props.images ?? []).flatMap((item): ImageRef[] => {
    const image = resolveImage(item.image ?? undefined, ctx, 'large');
    return image ? [image] : [];
  });
  if (images.length === 0) return <Notice ctx={ctx} type="Gallery" />;
  const title = txt(props.title);
  const label = txt(props.label);
  const index = txt(props.index);
  return (
    <Gallery
      railLabel={txt(props.railLabel) ?? title ?? 'ChefConnectMX'}
      images={images}
      layout={props.layout ?? 'rail'}
      {...(title ? { title } : {})}
      {...(label ? { label } : {})}
      {...(index ? { index } : {})}
      {...sectionStyle(props)}
    />
  );
}

function FeaturedAlliesView({ props, ctx }: ViewProps<'FeaturedAllies'>) {
  const allies = ctx.data.allies[allyQueryKey(props)] ?? [];
  const emptyText = txt(props.emptyText) ?? (ctx.editing ? ctx.notices?.noAllies : undefined);
  const link = cta(props.cta, ctx);
  return (
    <FeaturedAllies
      title={props.title ?? ''}
      allies={allies}
      layout={props.layout ?? 'editorial'}
      {...headingProps(props)}
      {...(emptyText ? { emptyText } : {})}
      {...(link ? { cta: link } : {})}
      {...sectionStyle(props)}
    />
  );
}

function ZonesView({ props, ctx }: ViewProps<'Zones'>) {
  if (ctx.data.zones.length === 0) return <Notice ctx={ctx} type="Zones" />;
  const link = cta(props.cta, ctx);
  return (
    <Zones
      title={props.title ?? ''}
      zones={ctx.data.zones}
      {...headingProps(props)}
      {...(link ? { cta: link } : {})}
      {...sectionStyle(props)}
    />
  );
}

function OccasionsView({ props, ctx }: ViewProps<'Occasions'>) {
  if (ctx.data.occasions.length === 0) return <Notice ctx={ctx} type="Occasions" />;
  return (
    <Occasions
      title={props.title ?? ''}
      items={ctx.data.occasions}
      {...headingProps(props)}
      {...sectionStyle(props)}
    />
  );
}

function ReviewsView({ props, ctx }: ViewProps<'Reviews'>) {
  const reviews = ctx.data.reviews.slice(0, props.limit ?? 3);
  if (reviews.length === 0 && ctx.data.reviewFallback.length === 0) {
    return <Notice ctx={ctx} type="Reviews" />;
  }
  const emptyIntro = txt(props.emptyIntro);
  return (
    <Reviews
      title={props.title ?? ''}
      reviews={reviews}
      empty={{
        title: txt(props.emptyTitle) ?? props.title ?? '',
        items: ctx.data.reviewFallback,
        ...(emptyIntro ? { intro: emptyIntro } : {}),
      }}
      {...headingProps(props)}
      {...sectionStyle(props)}
    />
  );
}

function FaqView({ props, ctx }: ViewProps<'Faq'>) {
  const items = (props.items ?? []).flatMap((item) => {
    const question = txt(item.question);
    if (!question) return [];
    const html = item.answer ?? '';
    return [
      {
        question,
        answer: htmlToText(html),
        content: <CmsProse html={html} locale={ctx.locale} className="space-y-3" />,
      },
    ];
  });
  if (items.length === 0) return <Notice ctx={ctx} type="Faq" />;
  const link = cta(props.cta, ctx);
  return (
    <Faq
      title={props.title ?? ''}
      items={items}
      layout={props.layout ?? 'split'}
      // Sin datos estructurados en el lienzo (el editor no es la página).
      schema={!ctx.editing && props.schema === true}
      group={`faq-${props.id}`}
      {...headingProps(props)}
      {...(link ? { cta: link } : {})}
      {...sectionStyle(props)}
    />
  );
}

function TrustView({ props, ctx }: ViewProps<'Trust'>) {
  const items = titledItems(props.items, ctx);
  if (items.length === 0) return <Notice ctx={ctx} type="Trust" />;
  const link = cta(props.cta, ctx);
  const note = txt(props.note);
  return (
    <Trust
      title={props.title ?? ''}
      items={items}
      {...headingProps(props)}
      {...(link ? { cta: link } : {})}
      {...(note ? { note } : {})}
      {...sectionStyle(props)}
    />
  );
}

function CtaView({ props, ctx }: ViewProps<'Cta'>) {
  const primary = cta(props.primary, ctx);
  if (!primary) return <Notice ctx={ctx} type="Cta" />;
  const secondary = cta(props.secondary, ctx);
  const label = txt(props.label);
  const text = txt(props.text);
  const note = txt(props.note);
  const mode = props.imageMode ?? 'none';
  const image =
    mode === 'photo'
      ? resolveImage(props.image ?? undefined, ctx, 'medium')
      : mode === 'frame'
        ? null
        : undefined;
  return (
    <Cta
      title={props.title ?? ''}
      primary={primary}
      {...(image !== undefined ? { image } : {})}
      {...(secondary ? { secondary } : {})}
      {...(label ? { label } : {})}
      {...(text ? { text } : {})}
      {...(note ? { note } : {})}
      {...sectionStyle(props)}
    />
  );
}

function ImageBandView({ props, ctx }: ViewProps<'ImageBand'>) {
  const text = txt(props.text);
  const caption = txt(props.caption);
  const anchor = cleanAnchor(props.anchor);
  return (
    <ImageBand
      image={resolveImage(props.image ?? undefined, ctx, 'full')}
      ratio={props.ratio ?? '21/9'}
      animation={props.animation ?? 'slide'}
      {...(text ? { text } : {})}
      {...(caption ? { caption } : {})}
      {...(anchor ? { id: anchor } : {})}
    />
  );
}

function EmbedView({ props, ctx }: ViewProps<'Embed'>) {
  const src = txt(props.src);
  if (!src) return <Notice ctx={ctx} type="Embed" />;
  if (!isEmbedAllowed(src)) {
    return <Notice ctx={ctx} type="Embed" message={ctx.notices?.embedNotAllowed} />;
  }
  const caption = txt(props.caption);
  return (
    <Embed
      src={src}
      title={txt(props.title) ?? txt(props.caption) ?? 'ChefConnectMX'}
      ratio={props.ratio ?? '16/9'}
      {...(props.width ? { width: props.width } : {})}
      {...(caption ? { caption } : {})}
      {...sectionStyle(props)}
    />
  );
}

function DividerView({ props }: ViewProps<'Divider'>) {
  const label = txt(props.label);
  return (
    <Divider
      {...(label ? { label } : {})}
      {...(props.background ? { background: props.background } : {})}
      {...(props.spacing ? { spacing: props.spacing } : {})}
      {...(props.animation ? { animation: props.animation } : {})}
    />
  );
}

/** Vista de cada tipo del catálogo (mismas claves que `shared/cms-blocks.json`). */
export const BLOCK_VIEWS: { readonly [T in CmsBlockType]: (props: ViewProps<T>) => ReactNode } = {
  Hero: HeroView,
  EditorialHero: EditorialHeroView,
  Statement: StatementView,
  TextImage: TextImageView,
  RichText: RichTextView,
  Steps: StepsView,
  Cards: CardsView,
  Gallery: GalleryView,
  FeaturedAllies: FeaturedAlliesView,
  Zones: ZonesView,
  Occasions: OccasionsView,
  Reviews: ReviewsView,
  Faq: FaqView,
  Trust: TrustView,
  Cta: CtaView,
  ImageBand: ImageBandView,
  Embed: EmbedView,
  Divider: DividerView,
};

/**
 * Ocultar en móvil (< 640 px) o en tableta (640–1023 px) con clases ya compiladas. En el lienzo del editor el bloque no
 * desaparece (se podría perder): se atenúa en ese ancho.
 */
function Visibility({
  hideMobile,
  hideTablet,
  editing,
  children,
}: {
  hideMobile?: boolean;
  hideTablet?: boolean;
  editing: boolean;
  children: ReactNode;
}) {
  if (!hideMobile && !hideTablet) return children;
  return (
    <div
      className={clsx(
        editing
          ? [hideMobile && 'max-sm:opacity-35', hideTablet && 'sm:max-lg:opacity-35']
          : [hideMobile && 'max-sm:hidden', hideTablet && 'sm:max-lg:hidden'],
      )}
    >
      {children}
    </div>
  );
}

/** Un bloque del contenido con sus props validadas. Un tipo desconocido o props ilegibles no se pintan. */
export function BlockView({
  type,
  props,
  ctx,
}: {
  type: string;
  props: unknown;
  ctx: BlockContext;
}) {
  if (!isBlockType(type)) return null;
  const data = readBlockProps(type, props);
  if (!data) return <Notice ctx={ctx} type={type} />;
  const View = BLOCK_VIEWS[type] as unknown as (props: {
    props: unknown;
    ctx: BlockContext;
  }) => ReactNode;
  const flags = data as { hideMobile?: boolean; hideTablet?: boolean };
  return (
    <Visibility
      editing={ctx.editing}
      {...(flags.hideMobile ? { hideMobile: true } : {})}
      {...(flags.hideTablet ? { hideTablet: true } : {})}
    >
      <View props={data} ctx={ctx} />
    </Visibility>
  );
}

/** Todos los bloques de una página, en orden. */
export function CmsBlocks({ blocks, ctx }: { blocks: readonly CmsBlockData[]; ctx: BlockContext }) {
  return blocks.map((block, i) => (
    <BlockView key={block.props.id || i} type={block.type} props={block.props} ctx={ctx} />
  ));
}
