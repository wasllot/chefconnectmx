import { clsx } from 'clsx';
import type { Locale } from '@/domain/shared/types';
import { sanitizeRichText } from '@/web/cms/sanitize';

/**
 * Estilo del texto enriquecido con los tokens de las secciones (mismo ritmo que `RichText` de F1): párrafos atenuados con
 * el primero como entradilla, subtítulos, listas con filetes y numeral dorado, citas con filete y enlaces subrayados.
 * Clases ya compiladas (variantes arbitrarias de Tailwind sobre los hijos): nunca CSS que venga de la base de datos.
 */
const PROSE = [
  'space-y-5 text-(--tone-muted)',
  '[&>p:first-child]:text-lead',
  '[&_strong]:font-semibold [&_strong]:text-(--tone-fg) [&_b]:font-semibold',
  '[&_a]:text-(--tone-fg) [&_a]:underline [&_a]:decoration-(--tone-accent) [&_a]:underline-offset-4 [&_a:hover]:text-(--tone-accent)',
  '[&_h2]:pt-4 [&_h2]:text-title [&_h2]:font-semibold [&_h2]:text-(--tone-fg)',
  '[&_h3]:pt-4 [&_h3]:text-title [&_h3]:font-semibold [&_h3]:text-(--tone-fg)',
  '[&_h4]:pt-2 [&_h4]:font-semibold [&_h4]:text-(--tone-fg) [&_h5]:font-semibold [&_h6]:font-semibold',
  '[&_ul]:border-t [&_ul]:border-(--tone-line) [&_ol]:border-t [&_ol]:border-(--tone-line) [&_ol]:list-decimal [&_ol]:pl-6',
  '[&_li]:border-b [&_li]:border-(--tone-line) [&_li]:py-3 [&_li]:text-sm [&_li>p]:m-0',
  "[&_ul>li]:relative [&_ul>li]:pl-8 [&_ul>li]:before:absolute [&_ul>li]:before:left-0 [&_ul>li]:before:text-(--tone-accent) [&_ul>li]:before:content-['—']",
  '[&_blockquote]:border-l [&_blockquote]:border-(--tone-accent) [&_blockquote]:py-1 [&_blockquote]:pl-6 [&_blockquote]:font-display [&_blockquote]:text-title [&_blockquote]:font-light [&_blockquote]:text-(--tone-fg)',
  '[&_hr]:border-(--tone-line) [&_code]:font-mono [&_code]:text-sm [&_pre]:overflow-x-auto [&_pre]:text-sm',
].join(' ');

/** HTML saneado al pintar (segunda barrera: la API ya lo saneó al guardar) con los enlaces del sitio en el idioma visitado. */
export function CmsProse({
  html,
  locale,
  className,
}: {
  html: string;
  locale: Locale;
  className?: string;
}) {
  const safe = sanitizeRichText(html, locale);
  if (!safe) return null;
  return <div className={clsx(PROSE, className)} dangerouslySetInnerHTML={{ __html: safe }} />;
}
