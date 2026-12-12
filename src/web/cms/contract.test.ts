import { readdirSync, existsSync } from 'node:fs';
import { join } from 'node:path';
import type { Field } from '@puckeditor/core';
import { describe, expect, it, vi } from 'vitest';
import { BLOCK_VIEWS } from '@/components/cms/blocks/views';
import { BLOCK_SCHEMAS, RICH_TEXT_FIELDS } from './blocks';
import { CMS_CATALOG } from './catalog';

// El config del editor importa los campos (cliente) que llaman a Server Actions y a next-intl: aquí no se ejecutan.
vi.mock('@/web/cms/actions', () => ({}));
vi.mock('@/web/cms/media-actions', () => ({}));
vi.mock('@/i18n/navigation', () => ({ Link: () => null, useRouter: () => ({}) }));
vi.mock('next-intl', () => ({
  useTranslations: () => (key: string) => key,
  useLocale: () => 'es',
}));

const { createEditorConfig } = await import('@/components/cms/editor/config');
const { RICH_TEXT_MARK } = await import('@/components/cms/editor/fields');

const sharedTypes = CMS_CATALOG.blocks.map((block) => block.type);
const config = createEditorConfig((key) => key, 'es', [{ slug: 'sayulita', name: 'Sayulita' }]);

/** Rutas (`body`, `items[].answer`) de los campos marcados como texto enriquecido en un bloque del config. */
function richTextPaths(fields: Record<string, Field>, prefix = ''): string[] {
  return Object.entries(fields).flatMap(([name, field]) => {
    const path = `${prefix}${name}`;
    if (field.type === 'array')
      return richTextPaths(field.arrayFields as Record<string, Field>, `${path}[].`);
    if (field.type === 'object')
      return richTextPaths(field.objectFields as Record<string, Field>, `${path}.`);
    return field.metadata?.[RICH_TEXT_MARK] === true ? [path] : [];
  });
}

describe('contrato del builder con shared/cms-blocks.json', () => {
  it('los tipos de bloque del config de Puck son exactamente los del catálogo compartido', () => {
    expect(Object.keys(config.components).sort()).toEqual([...sharedTypes].sort());
    expect(new Set(sharedTypes).size).toBe(sharedTypes.length);
  });

  it('las vistas y los esquemas zod cubren exactamente los mismos tipos', () => {
    expect(Object.keys(BLOCK_VIEWS).sort()).toEqual([...sharedTypes].sort());
    expect(Object.keys(BLOCK_SCHEMAS).sort()).toEqual([...sharedTypes].sort());
  });

  it('los campos que se pintan como HTML son exactamente los declarados en richText', () => {
    for (const block of CMS_CATALOG.blocks) {
      const component = config.components[block.type]!;
      const marked = richTextPaths((component.fields ?? {}) as Record<string, Field>).sort();
      expect(marked, block.type).toEqual([...block.richText].sort());
      expect(
        [...(RICH_TEXT_FIELDS[block.type as keyof typeof BLOCK_SCHEMAS] ?? [])].sort(),
        block.type,
      ).toEqual([...block.richText].sort());
    }
  });

  it('los bloques dinámicos del catálogo son los que resuelven datos en el servidor', () => {
    expect(
      CMS_CATALOG.blocks
        .filter((b) => b.dynamic)
        .map((b) => b.type)
        .sort(),
    ).toEqual(['FeaturedAllies', 'Occasions', 'Reviews', 'Zones']);
  });
});

describe('contrato de rutas: carpetas de src/app/[locale] y segmentos reservados', () => {
  const base = join(process.cwd(), 'src', 'app', '[locale]');
  const folders = readdirSync(base, { withFileTypes: true })
    .filter((entry) => entry.isDirectory())
    .map((entry) => entry.name)
    // Segmentos dinámicos (`[type]`, `[...path]`) y grupos de rutas no ocupan un segmento fijo de la URL.
    .filter((name) => !name.startsWith('[') && !name.startsWith('('));

  it('cada carpeta de src/app/[locale] está en reservedSegments (falla si se agrega una sin reservarla)', () => {
    const reserved = new Set(CMS_CATALOG.reservedSegments);
    const missing = folders.filter((folder) => !reserved.has(folder));
    expect(missing).toEqual([]);
  });

  it('los tipos de aliado (ambos idiomas) y las rutas técnicas también están reservados', () => {
    for (const segment of [
      'chef',
      'mixologo',
      'mixologist',
      'sommelier',
      'api',
      'auth',
      'dev',
      '_next',
      'es',
      'en',
    ]) {
      expect(CMS_CATALOG.reservedSegments).toContain(segment);
    }
  });

  it('cada ruta editable es una página en código que existe y cae en un segmento reservado', () => {
    for (const path of CMS_CATALOG.editablePaths) {
      const segments = path.slice(1).split('/');
      expect(CMS_CATALOG.reservedSegments, path).toContain(segments[0]);
      const direct = join(base, ...segments, 'page.tsx');
      const dynamic = join(base, segments[0]!, '[doc]', 'page.tsx');
      expect(existsSync(direct) || existsSync(dynamic), path).toBe(true);
    }
  });
});
