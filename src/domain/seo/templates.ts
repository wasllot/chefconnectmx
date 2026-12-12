/**
 * Plantillas de título y descripción con variables (`%%title%% %%sep%% %%sitename%%`). La fuente de verdad es la API
 * (`SeoTemplateRenderer` en Laravel, docs/API-CMS.md §1.3); esta versión hace lo mismo para las vistas previas en
 * vivo del panel, sin esperar a guardar.
 *
 * Reglas: una variable desconocida o vacía se omite; los separadores repetidos o en los extremos se colapsan; se
 * limpian espacios dobles, espacios antes de puntuación y puntos dobles; la primera letra va en mayúscula.
 */

export const TEMPLATE_VARIABLES = [
  'title',
  'sitename',
  'sep',
  'excerpt',
  'zone',
  'ally_name',
  'ally_type',
  'cuisine',
  'price_from',
  'occasion',
  'page',
  'currentyear',
] as const;
export type TemplateVariable = (typeof TEMPLATE_VARIABLES)[number];

export type TemplateVars = Partial<Readonly<Record<TemplateVariable, string>>>;

/** Variables que tienen sentido en cada tipo de entidad (para las fichas del editor). */
export const VARIABLES_BY_ENTITY: Readonly<Record<SeoEntityKind, readonly TemplateVariable[]>> = {
  page: ['title', 'sitename', 'sep', 'excerpt', 'currentyear'],
  ally: [
    'ally_name',
    'ally_type',
    'zone',
    'cuisine',
    'price_from',
    'excerpt',
    'sitename',
    'sep',
    'currentyear',
  ],
  zone: ['zone', 'title', 'sitename', 'sep', 'currentyear'],
  occasion: ['occasion', 'title', 'sitename', 'sep', 'currentyear'],
  listing: ['title', 'page', 'sitename', 'sep', 'currentyear'],
};

export type SeoEntityKind = 'page' | 'ally' | 'zone' | 'occasion' | 'listing';

/** Marca interna del separador (un carácter que no aparece en textos reales). */
const SEP_MARK = '␞';

function tidy(text: string): string {
  return text
    .replace(/\s+/gu, ' ')
    .replace(/\s+([,.;:!?])/gu, '$1')
    .replace(/(?<!\.)\.\.(?!\.)/gu, '.')
    .replace(/[,;:]+(?=[.,;:])/gu, '')
    .trim()
    .replace(/^[\s,;:·|–—-]+|[\s,;:·|–—-]+$/gu, '');
}

const capitalize = (text: string): string =>
  text === '' ? '' : text.charAt(0).toLocaleUpperCase() + text.slice(1);

/** Aplica una plantilla con sus variables y el separador del sitio. */
export function renderTemplate(template: string, vars: TemplateVars, separator: string): string {
  const text = template.replace(/%%([a-zA-Z_]+)%%/g, (_, name: string) => {
    const key = name.toLowerCase();
    return key === 'sep' ? SEP_MARK : (vars[key as TemplateVariable] ?? '').trim();
  });
  const parts = text
    .split(SEP_MARK)
    .map(tidy)
    .filter((part) => part !== '');
  const sep = separator.trim() || '·';
  return capitalize(parts.join(` ${sep} `));
}

/** ¿El texto usa alguna variable? (Para avisar que la vista previa depende de la plantilla.) */
export const hasVariables = (text: string): boolean => /%%[a-zA-Z_]+%%/.test(text);
