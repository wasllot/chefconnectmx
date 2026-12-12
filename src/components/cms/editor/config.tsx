'use client';

import type { ComponentConfig, Config, Field, Fields } from '@puckeditor/core';
import type { ReactNode } from 'react';
import { ALLY_TYPES } from '@/domain/ally/ally-type';
import {
  ANIMATIONS,
  BACKGROUNDS,
  ICON_NAMES,
  RICH_TEXT_FIELDS,
  SPACINGS,
  WIDTHS,
  type CmsBlockType,
} from '@/web/cms/blocks';
import { blockLabel } from '@/web/cms/catalog';
import { EditorBlock } from './editor-context';
import { imageField, linkField, richTextField } from './fields';

/** Traductor de `cms.*` (lo arma el editor con `useTranslations('cms')`). */
export type CmsTranslate = (key: string, values?: Record<string, string | number>) => string;

type AnyFields = Record<string, Field>;

/**
 * Config de Puck del editor: los 18 bloques de `shared/cms-blocks.json` con los mismos `type`, sus campos en el idioma del
 * panel, valores por omisión y el render compartido con el sitio (`BlockView`). Los textos van como `text`/`textarea`, las
 * listas como `array`, los estilos como `select`/`radio` de listas cerradas, los enlaces, imágenes y texto enriquecido con
 * campos propios.
 */
export function createEditorConfig(
  t: CmsTranslate,
  uiLocale: 'es' | 'en',
  zones: readonly { slug: string; name: string }[],
): Config {
  const f = (key: string) => t(`fields.${key}`);
  const text = (key: string): Field => ({ type: 'text', label: f(key) });
  const area = (key: string): Field => ({ type: 'textarea', label: f(key) });
  const bool = (key: string): Field => ({
    type: 'radio',
    label: f(key),
    options: [
      { label: f('yes'), value: true },
      { label: f('no'), value: false },
    ],
  });
  const select = (key: string, values: readonly string[], options = key): Field => ({
    type: 'select',
    label: f(key),
    options: values.map((value) => ({ label: t(`options.${options}.${value}`), value })),
  });
  const literal = (key: string, values: readonly string[]): Field => ({
    type: 'select',
    label: f(key),
    options: values.map((value) => ({ label: value.replace('/', ':'), value })),
  });
  const number = (key: string, min: number, max: number): Field => ({
    type: 'number',
    label: f(key),
    min,
    max,
    step: 1,
  });
  const icon: Field = {
    type: 'select',
    label: f('icon'),
    options: [
      { label: t('options.icon.none'), value: null },
      ...ICON_NAMES.map((name) => ({ label: t(`options.icon.${name}`), value: name })),
    ],
  };
  const summary =
    (key: string) =>
    (item: Record<string, unknown>, index?: number): string => {
      const value = item[key];
      return typeof value === 'string' && value.trim()
        ? value.slice(0, 60)
        : `${f('item')} ${(index ?? 0) + 1}`;
    };
  const list = (
    key: string,
    itemFields: AnyFields,
    titleKey: string,
    max: number,
    defaults: Record<string, unknown>,
  ): Field => ({
    type: 'array',
    label: f(key),
    arrayFields: itemFields,
    getItemSummary: summary(titleKey),
    defaultItemProps: defaults,
    max,
  });

  const style = (options: { width?: boolean } = {}): AnyFields => ({
    background: select('background', BACKGROUNDS),
    spacing: select('spacing', SPACINGS),
    ...(options.width ? { width: select('width', WIDTHS) } : {}),
    animation: select('animation', ANIMATIONS),
    anchor: text('anchor'),
    ruleTop: bool('ruleTop'),
    hideMobile: bool('hideMobile'),
    hideTablet: bool('hideTablet'),
  });
  const visibility: AnyFields = { hideMobile: bool('hideMobile'), hideTablet: bool('hideTablet') };
  const heading: AnyFields = {
    index: text('index'),
    label: text('label'),
    title: text('title'),
    intro: area('intro'),
  };
  const rich = (type: CmsBlockType, key: string): Field => {
    // Solo los campos declarados en el contrato pintan HTML.
    if (!RICH_TEXT_FIELDS[type]?.includes(key))
      throw new Error(`${type}.${key} no es texto enriquecido`);
    return richTextField(f(key === 'items[].answer' ? 'answer' : key));
  };
  const titledItem = (withImage: boolean): AnyFields => ({
    title: { type: 'text', label: f('itemTitle') },
    text: { type: 'textarea', label: f('itemText') },
    icon,
    ...(withImage ? { image: imageField(f('image')) } : {}),
    link: linkField(f('link')),
  });

  const block = (
    type: CmsBlockType,
    fields: AnyFields,
    defaultProps: Record<string, unknown>,
  ): ComponentConfig => ({
    label: blockLabel(type, uiLocale),
    fields: fields as Fields,
    defaultProps,
    render: (props) => <EditorBlock type={type} props={props} />,
  });

  const components: Record<CmsBlockType, ComponentConfig> = {
    Hero: block(
      'Hero',
      {
        eyebrow: text('eyebrow'),
        title: area('title'),
        subtitle: area('subtitle'),
        primaryCta: linkField(f('primaryCta')),
        secondaryCta: linkField(f('secondaryCta')),
        image: imageField(f('image')),
        facts: list('facts', { text: { type: 'text', label: f('fact') } }, 'text', 3, { text: '' }),
        showZones: bool('showZones'),
        zonesLabel: text('zonesLabel'),
        scrub: bool('scrub'),
        ...visibility,
      },
      { title: '', facts: [], showZones: false, scrub: true },
    ),
    EditorialHero: block(
      'EditorialHero',
      {
        label: text('label'),
        title: area('title'),
        intro: area('intro'),
        background: select('background', ['night', 'charcoal', 'cream']),
        imageLayout: select('imageLayout', ['arch', 'band', 'none']),
        image: imageField(f('image')),
        primaryCta: linkField(f('primaryCta')),
        secondaryCta: linkField(f('secondaryCta')),
        anchor: text('anchor'),
        ...visibility,
      },
      { title: '', background: 'night', imageLayout: 'arch' },
    ),
    Statement: block(
      'Statement',
      {
        index: text('index'),
        label: text('label'),
        text: area('text'),
        figures: list(
          'figures',
          {
            value: { type: 'text', label: f('figureValue') },
            label: { type: 'text', label: f('figureLabel') },
          },
          'label',
          4,
          { value: '', label: '' },
        ),
        cta: linkField(f('cta')),
        ...style(),
      },
      { text: '', figures: [], background: 'cream', spacing: 'm', animation: 'slide' },
    ),
    TextImage: block(
      'TextImage',
      {
        label: text('label'),
        title: area('title'),
        body: rich('TextImage', 'body'),
        bullets: list('bullets', { text: { type: 'text', label: f('bullet') } }, 'text', 8, {
          text: '',
        }),
        primaryCta: linkField(f('primaryCta')),
        secondaryCta: linkField(f('secondaryCta')),
        image: imageField(f('image')),
        secondaryImage: imageField(f('secondaryImage')),
        imageSide: select('imageSide', ['right', 'left']),
        ratio: literal('ratio', ['4/5', '3/2', '1/1', '5/4']),
        arch: bool('arch'),
        offset: bool('offset'),
        ...style(),
      },
      {
        title: '',
        body: '',
        bullets: [],
        imageSide: 'right',
        ratio: '4/5',
        arch: false,
        offset: true,
        background: 'cream',
        spacing: 'm',
        animation: 'slide',
      },
    ),
    RichText: block(
      'RichText',
      {
        label: text('label'),
        title: area('title'),
        body: rich('RichText', 'body'),
        ...style({ width: true }),
      },
      { title: '', body: '', background: 'cream', spacing: 'm', width: 'text', animation: 'slide' },
    ),
    Steps: block(
      'Steps',
      {
        ...heading,
        steps: list('steps', titledItem(true), 'title', 5, { title: '', text: '' }),
        closing: area('closing'),
        cta: linkField(f('cta')),
        layout: select('layout', ['sticky', 'columns']),
        ...style(),
      },
      {
        title: '',
        steps: [],
        layout: 'sticky',
        background: 'charcoal',
        spacing: 'm',
        animation: 'slide',
      },
    ),
    Cards: block(
      'Cards',
      {
        ...heading,
        items: list('items', titledItem(true), 'title', 6, { title: '', text: '' }),
        layout: select('layout', ['columns', 'panels']),
        columns: {
          type: 'select',
          label: f('columns'),
          options: [
            { label: t('options.columns.auto'), value: 'auto' },
            { label: '2', value: '2' },
            { label: '3', value: '3' },
            { label: '4', value: '4' },
          ],
        },
        cta: linkField(f('cta')),
        ...style(),
      },
      {
        items: [],
        layout: 'columns',
        columns: 'auto',
        background: 'cream',
        spacing: 'm',
        animation: 'slide',
      },
    ),
    Gallery: block(
      'Gallery',
      {
        index: text('index'),
        label: text('label'),
        title: text('title'),
        railLabel: text('railLabel'),
        images: list('images', { image: imageField(f('image')) }, 'image', 24, { image: null }),
        layout: select('layout', ['rail', 'mosaic']),
        ...style(),
      },
      { images: [], layout: 'rail', background: 'bone', spacing: 'm', animation: 'slide' },
    ),
    FeaturedAllies: block(
      'FeaturedAllies',
      {
        ...heading,
        allyType: select('allyType', ['any', ...ALLY_TYPES]),
        zone: {
          type: 'select',
          label: f('zone'),
          options: [
            { label: t('options.zone.any'), value: '' },
            ...zones.map((zone) => ({ label: zone.name, value: zone.slug })),
          ],
        },
        limit: number('limit', 1, 12),
        layout: select('layout', ['editorial', 'grid']),
        emptyText: area('emptyText'),
        cta: linkField(f('cta')),
        ...style(),
      },
      {
        title: '',
        allyType: 'any',
        zone: '',
        limit: 3,
        layout: 'editorial',
        background: 'cream',
        spacing: 'm',
        animation: 'slide',
      },
    ),
    Zones: block(
      'Zones',
      { ...heading, cta: linkField(f('cta')), ...style() },
      { title: '', background: 'night', spacing: 'm', animation: 'slide' },
    ),
    Occasions: block(
      'Occasions',
      { ...heading, ...style() },
      { title: '', background: 'bone', spacing: 'm', animation: 'slide' },
    ),
    Reviews: block(
      'Reviews',
      {
        ...heading,
        limit: number('limit', 1, 6),
        emptyTitle: text('emptyTitle'),
        emptyIntro: area('emptyIntro'),
        ...style(),
      },
      { title: '', limit: 3, background: 'cream', spacing: 'm', animation: 'slide' },
    ),
    Faq: block(
      'Faq',
      {
        ...heading,
        items: list(
          'questions',
          {
            question: { type: 'text', label: f('question') },
            answer: rich('Faq', 'items[].answer'),
          },
          'question',
          40,
          { question: '', answer: '' },
        ),
        layout: select('layout', ['split', 'stacked']),
        schema: bool('schema'),
        cta: linkField(f('cta')),
        ...style(),
      },
      {
        title: '',
        items: [],
        layout: 'split',
        schema: false,
        background: 'cream',
        spacing: 'm',
        animation: 'slide',
      },
    ),
    Trust: block(
      'Trust',
      {
        ...heading,
        items: list('items', titledItem(false), 'title', 4, { title: '', text: '' }),
        note: text('note'),
        cta: linkField(f('cta')),
        ...style(),
      },
      { title: '', items: [], background: 'bone', spacing: 'm', animation: 'slide' },
    ),
    Cta: block(
      'Cta',
      {
        label: text('label'),
        title: area('title'),
        text: area('text'),
        primary: linkField(f('primary')),
        secondary: linkField(f('secondary')),
        imageMode: select('imageMode', ['none', 'frame', 'photo']),
        image: imageField(f('image')),
        note: text('note'),
        ...style(),
      },
      { title: '', imageMode: 'none', background: 'charcoal', spacing: 'm', animation: 'slide' },
    ),
    ImageBand: block(
      'ImageBand',
      {
        image: imageField(f('image')),
        text: area('text'),
        caption: text('caption'),
        ratio: literal('ratio', ['21/9', '16/9']),
        animation: select('animation', ANIMATIONS),
        anchor: text('anchor'),
        ...visibility,
      },
      { ratio: '21/9', animation: 'slide' },
    ),
    Embed: block(
      'Embed',
      {
        title: text('embedTitle'),
        src: { type: 'text', label: `${f('src')} — ${f('srcHint')}` },
        ratio: literal('ratio', ['16/9', '4/3', '1/1']),
        caption: text('caption'),
        ...style({ width: true }),
      },
      {
        title: '',
        src: '',
        ratio: '16/9',
        background: 'cream',
        spacing: 'm',
        width: 'wide',
        animation: 'slide',
      },
    ),
    Divider: block(
      'Divider',
      {
        label: text('label'),
        background: select('background', BACKGROUNDS),
        spacing: select('spacing', SPACINGS),
        animation: select('animation', ANIMATIONS),
        ...visibility,
      },
      { background: 'cream', spacing: 's', animation: 'slide' },
    ),
  };

  return {
    categories: {
      heroes: { title: t('blocks.categories.heroes'), components: ['Hero', 'EditorialHero'] },
      content: {
        title: t('blocks.categories.content'),
        components: ['Statement', 'TextImage', 'RichText', 'Steps', 'Cards', 'Faq'],
      },
      catalog: {
        title: t('blocks.categories.catalog'),
        components: ['FeaturedAllies', 'Zones', 'Occasions', 'Reviews'],
      },
      trust: { title: t('blocks.categories.trust'), components: ['Trust', 'Cta'] },
      media: {
        title: t('blocks.categories.media'),
        components: ['Gallery', 'ImageBand', 'Embed', 'Divider'],
      },
    },
    components,
    root: {
      fields: {},
      render: ({ children }: { children: ReactNode }) => (
        <div className="min-h-[60vh] bg-cream">{children}</div>
      ),
    },
  };
}
