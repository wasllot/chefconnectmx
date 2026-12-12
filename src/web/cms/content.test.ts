import { describe, expect, it } from 'vitest';
import type { CmsPuckData } from '@/application/read-models/cms';
import { blocksOf, checkContent, emptyPuckData, puckDataOf, toEnvelope } from './content';
import { dynamicNeeds } from './dynamic-needs';
import { readBlockProps } from './blocks';
import { allyQueryKey } from '@/components/cms/blocks/context';

const page = (content: CmsPuckData['content']): CmsPuckData => ({
  root: { props: { title: 'X' } },
  content,
  zones: {},
});

describe('sobre del contenido y validación del BFF', () => {
  it('arma el sobre con el esquema y la versión de Puck del contrato', () => {
    expect(toEnvelope(emptyPuckData('Nosotros'))).toEqual({
      schema: 1,
      puck: { root: { props: { title: 'Nosotros' } }, content: [], zones: {} },
      editor: { puck: '0.24.2' },
    });
  });

  it('acepta un contenido válido', () => {
    const check = checkContent(
      toEnvelope(
        page([
          {
            type: 'Hero',
            props: { id: 'h', title: 'Hola', primaryCta: { label: 'Ver', href: '/allies' } },
          },
          { type: 'RichText', props: { id: 'r', body: '<p>Texto</p>', background: 'night' } },
        ]),
      ),
    );
    expect(check.ok).toBe(true);
  });

  it('rechaza tipos fuera del catálogo, enlaces peligrosos, valores fuera de lista y textos largos', () => {
    const check = checkContent(
      toEnvelope(
        page([
          {
            type: 'Hero',
            props: { id: 'h', primaryCta: { label: 'x', href: 'javascript:alert(1)' } },
          },
          { type: 'Embed', props: { id: 'e', src: 'https://evil.com/x' } },
          { type: 'Statement', props: { id: 's', background: 'rosa' } },
          { type: 'Cta', props: { id: 'c', title: 'x'.repeat(5001) } },
        ]),
      ),
    );
    expect(check.ok).toBe(false);
    if (check.ok) return;
    const paths = check.issues.map((issue) => issue.path);
    expect(paths).toContain('puck.content[0].props.primaryCta.href');
    expect(paths).toContain('puck.content[1].props.src');
    expect(paths).toContain('puck.content[2].props.background');
    expect(paths).toContain('puck.content[3].props.title');
    expect(check.issues.find((i) => i.path.endsWith('src'))?.message).toBe('embed_not_allowed');

    const unknown = checkContent(toEnvelope(page([{ type: 'Iframe', props: { id: 'i' } }])));
    expect(unknown.ok).toBe(false);
  });

  it('rechaza un sobre con claves desconocidas o más bloques de los permitidos', () => {
    expect(checkContent({ ...toEnvelope(emptyPuckData()), extra: 1 }).ok).toBe(false);
    const many = page(
      Array.from({ length: 601 }, (_, i) => ({ type: 'Divider', props: { id: `d${i}` } })),
    );
    const check = checkContent(toEnvelope(many));
    expect(check.ok).toBe(false);
    if (!check.ok) expect(check.issues.some((i) => i.message === 'too_many_blocks')).toBe(true);
  });

  it('lee el Data de una versión aunque venga vacía y recorre zonas', () => {
    expect(puckDataOf(null, 'T')).toEqual(emptyPuckData('T'));
    const data: CmsPuckData = {
      root: { props: {} },
      content: [{ type: 'Divider', props: { id: 'a' } }],
      zones: { 'a:z': [{ type: 'Divider', props: { id: 'b' } }] },
    };
    expect(blocksOf(data).map((b) => b.props.id)).toEqual(['a', 'b']);
  });

  it('lee las props para pintar descartando solo lo inválido', () => {
    expect(
      readBlockProps('Hero', { id: 'h', title: 'Hola', background: 'rosa', facts: 'no es lista' }),
    ).toEqual({ id: 'h', title: 'Hola' });
    expect(readBlockProps('Hero', null)).toBeNull();
  });
});

describe('consultas de los bloques dinámicos', () => {
  it('junta zonas, ocasiones, reseñas y consultas de aliados sin repetir', () => {
    const needs = dynamicNeeds([
      { type: 'Hero', props: { id: 'h', showZones: true } },
      { type: 'FeaturedAllies', props: { id: 'a', allyType: 'chef', zone: 'sayulita', limit: 4 } },
      { type: 'FeaturedAllies', props: { id: 'b', allyType: 'chef', zone: 'sayulita', limit: 4 } },
      { type: 'FeaturedAllies', props: { id: 'c', allyType: 'pirata', limit: 99 } },
      { type: 'Reviews', props: { id: 'r', limit: 5 } },
      { type: 'Occasions', props: { id: 'o' } },
    ]);
    expect(needs.zones).toBe(true);
    expect(needs.occasions).toBe(true);
    expect(needs.reviews).toBe(5);
    expect(needs.allies.map(allyQueryKey)).toEqual(['chef|sayulita|4', 'any|any|12']);
  });

  it('una página sin bloques dinámicos no pide nada', () => {
    expect(dynamicNeeds([{ type: 'RichText', props: { id: 'x' } }])).toEqual({
      zones: false,
      occasions: false,
      reviews: 0,
      allies: [],
    });
  });
});
