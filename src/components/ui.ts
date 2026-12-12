/**
 * Clases de Tailwind compartidas, para que botones y campos se vean igual en todo el sitio.
 *
 * Las claves históricas (`buttonPrimary`, `input`, `card`…) las usan también los flujos de reserva, cuentas y paneles:
 * conservan su nombre y su papel, con el estilo sobrio de la marca (sin efectos). Las piezas del sitio público premium
 * (`pill*`, `linkDraw`, `fieldLine`…) viven abajo; las variables `--tone-*` las definen las utilidades `tone-dark` y
 * `tone-light` de `globals.css`, así un mismo componente funciona sobre fondo oscuro o claro.
 */
const buttonBase =
  'inline-flex min-h-11 items-center justify-center gap-2 rounded-full px-5 py-2.5 text-sm font-semibold transition-colors duration-200 disabled:cursor-not-allowed disabled:opacity-60';

const pillBase =
  'inline-flex min-h-12 items-center justify-center gap-3 rounded-full px-7 text-sm font-semibold tracking-wide whitespace-nowrap disabled:cursor-not-allowed disabled:opacity-60';

export const ui = {
  /** Dorado de la marca con texto negro (el blanco no tiene contraste suficiente sobre el dorado). */
  buttonPrimary: `${buttonBase} bg-brand-500 text-night hover:bg-brand-400 active:bg-brand-600`,
  buttonSecondary: `${buttonBase} border border-ink/25 bg-white text-ink hover:border-ink/60 hover:bg-cream`,
  buttonDanger: `${buttonBase} border border-danger/30 bg-white text-danger hover:bg-danger/5`,
  buttonLarge: 'min-h-12 px-7 py-3 text-base',
  /** Campo con caja y etiqueta visible: el que se usa en reserva, pago y cuentas. */
  input:
    'w-full min-h-11 rounded-md border border-ink/20 bg-white px-3.5 py-2.5 text-[0.9375rem] text-ink placeholder:text-stone/70 transition-colors hover:border-ink/40 focus:border-brand-700',
  label: 'mb-1.5 block text-sm font-semibold text-ink',
  hint: 'mt-1.5 text-xs leading-relaxed text-stone',
  card: 'rounded-lg border border-ink/10 bg-white p-6 sm:p-7',
  container: 'mx-auto w-full max-w-6xl px-5',
  eyebrow: 'text-label font-semibold uppercase tracking-[0.16em] text-brand-700',
  /** Bloque de apertura oscuro (portada y landings), como el de la portada del sitio actual. */
  hero: 'bg-charcoal text-white',
  heroEyebrow: 'text-label font-semibold uppercase tracking-[0.16em] text-brand-400',

  /* ——— Sitio público premium ——— */
  /** Botón primario: píldora dorada (texto negro) con relleno que barre al pasar el cursor. Alto ≥ 48 px. */
  pillGold: `${pillBase} btn-sweep bg-brand-500 text-night`,
  /** Botón secundario: contorno de 1 px que toma el color del texto (sirve en oscuro y en claro). */
  pillOutline: `${pillBase} border border-current/40 transition-colors duration-300 hover:border-current hover:bg-current/5`,
  /** Enlace de texto con subrayado que se dibuja. */
  linkDraw: 'link-draw inline-flex items-center gap-2 font-semibold',
  /** Etiqueta de sección (MAYÚSCULAS pequeñas, dorado según el tono). */
  sectionLabel: 'label text-(--tone-accent)',
  /** Texto secundario según el tono. */
  muted: 'text-(--tone-muted)',
  /** Campo de línea (pie y formularios de marketing). */
  fieldLine: 'field-line',
  /** Chip de filtro con contorno fino. */
  chip: 'inline-flex min-h-11 items-center gap-2 rounded-full border border-(--tone-line-strong) px-4 text-sm font-medium transition-colors duration-200 hover:border-(--tone-fg)',
  chipActive:
    'inline-flex min-h-11 items-center gap-2 rounded-full border border-brand-500 bg-brand-500 px-4 text-sm font-semibold text-night',
} as const;
