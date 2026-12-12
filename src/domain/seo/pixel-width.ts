/**
 * Ancho aproximado de un texto en píxeles, para el medidor del título SEO y el recorte de las vistas previas de
 * Google. Usa los avances de Arial (unidades por em = 2048; Liberation Sans tiene las mismas métricas), que es la
 * familia con la que Google pinta los resultados. Es una aproximación: Google no publica su límite exacto ni su
 * tipografía, y el corte real puede variar unos píxeles (docs/research/03 §3.5.4).
 */

const UNITS_PER_EM = 2048;
/** Avance por omisión (el de una minúscula media) para caracteres sin medida. */
const DEFAULT_ADVANCE = 1139;

// prettier-ignore
const ADVANCES: Readonly<Record<string, number>> = {
  ' ': 569, '!': 569, '"': 727, '#': 1139, $: 1139, '%': 1821, '&': 1366, "'": 391, '(': 682, ')': 682,
  '*': 797, '+': 1196, ',': 569, '-': 682, '.': 569, '/': 569, ':': 569, ';': 569, '<': 1196, '=': 1196,
  '>': 1196, '?': 1139, '@': 2079, '[': 569, '\\': 569, ']': 569, '^': 961, _: 1139, '`': 682, '{': 684,
  '|': 532, '}': 684, '~': 1196,
  '0': 1139, '1': 1139, '2': 1139, '3': 1139, '4': 1139, '5': 1139, '6': 1139, '7': 1139, '8': 1139, '9': 1139,
  a: 1139, b: 1139, c: 1024, d: 1139, e: 1139, f: 569, g: 1139, h: 1139, i: 455, j: 455, k: 1024, l: 455,
  m: 1706, n: 1139, o: 1139, p: 1139, q: 1139, r: 682, s: 1024, t: 569, u: 1139, v: 1024, w: 1479, x: 1024,
  y: 1024, z: 1024,
  A: 1366, B: 1366, C: 1479, D: 1479, E: 1366, F: 1251, G: 1593, H: 1479, I: 569, J: 1024, K: 1366, L: 1139,
  M: 1706, N: 1479, O: 1593, P: 1366, Q: 1593, R: 1479, S: 1366, T: 1251, U: 1479, V: 1366, W: 1933, X: 1366,
  Y: 1366, Z: 1251,
  '·': 683, '–': 1139, '—': 2048, '…': 2048, '¿': 1251, '¡': 682, '«': 1139, '»': 1139, '“': 682, '”': 682,
  '‘': 455, '’': 455, '•': 717, '€': 1139,
};

/** Avance de un carácter en unidades de Arial; las letras con tilde miden como su base. */
function advance(char: string): number {
  const known = ADVANCES[char];
  if (known !== undefined) return known;
  const base = char.normalize('NFD').charAt(0);
  return ADVANCES[base] ?? DEFAULT_ADVANCE;
}

/** Ancho en píxeles de un texto con Arial al tamaño dado (Google: 20 px en el título de escritorio). */
export function textWidth(text: string, fontSizePx = 20): number {
  let units = 0;
  for (const char of text) units += advance(char);
  return Math.round((units / UNITS_PER_EM) * fontSizePx * 10) / 10;
}

/** Límite convencional del título en el resultado de escritorio (≈ 600 px a 20 px). */
export const TITLE_MAX_WIDTH_PX = 600;

/**
 * Recorta un texto para que, con «…», no pase del ancho dado. Corta en el último espacio si queda razonablemente
 * cerca (como lo hace Google); si no, a media palabra.
 */
export function truncateToWidth(
  text: string,
  maxWidthPx: number,
  fontSizePx = 20,
): { readonly text: string; readonly truncated: boolean } {
  const clean = text.trim();
  if (textWidth(clean, fontSizePx) <= maxWidthPx) return { text: clean, truncated: false };
  const ellipsis = textWidth(' …', fontSizePx);
  let width = 0;
  let cut = 0;
  const chars = [...clean];
  for (; cut < chars.length; cut++) {
    const next = width + (advance(chars[cut]!) / UNITS_PER_EM) * fontSizePx;
    if (next + ellipsis > maxWidthPx) break;
    width = next;
  }
  let kept = chars.slice(0, cut).join('');
  const space = kept.lastIndexOf(' ');
  if (space > kept.length * 0.7) kept = kept.slice(0, space);
  return { text: `${kept.replace(/[\s,;:·|–—-]+$/u, '')} …`, truncated: true };
}

/** Recorta por caracteres (la descripción de Google se corta hacia los 156 en escritorio). */
export function truncateToLength(
  text: string,
  maxChars: number,
): { readonly text: string; readonly truncated: boolean } {
  const clean = text.trim();
  if (clean.length <= maxChars) return { text: clean, truncated: false };
  let kept = clean.slice(0, maxChars);
  const space = kept.lastIndexOf(' ');
  if (space > maxChars * 0.7) kept = kept.slice(0, space);
  return { text: `${kept.replace(/[\s,;:·|–—-]+$/u, '')} …`, truncated: true };
}
