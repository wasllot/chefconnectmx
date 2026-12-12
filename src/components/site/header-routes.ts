/**
 * Rutas (sin prefijo de idioma) que abren con un héroe oscuro: ahí el encabezado empieza transparente, encima del héroe,
 * y se vuelve sólido al bajar. En el resto (reserva, cuentas, paneles) es sólido desde el principio y no tapa nada.
 * Las páginas del builder no van aquí: declaran su tono en su raíz (`data-hero`, ver `src/web/cms/hero-tone.ts`) y eso
 * manda sobre esta lista (una página del CMS puede reemplazar una de estas rutas y abrir con un bloque claro).
 */
const EXACT = new Set([
  '/',
  '/allies',
  '/how-it-works',
  '/guarantee',
  '/verification',
  '/become-an-ally',
  '/faq',
]);

const PATTERNS = [
  /^\/zones\/[^/]+$/,
  /^\/occasions\/[^/]+$/,
  // Perfil público del aliado: /chef/<slug>, /mixologo/<slug>, /mixologist/<slug>, /sommelier/<slug> (sin /book).
  /^\/(chef|mixologo|mixologist|sommelier)\/[^/]+$/,
];

export function hasDarkHero(pathname: string): boolean {
  const path = pathname.replace(/\/$/, '') || '/';
  return EXACT.has(path) || PATTERNS.some((pattern) => pattern.test(path));
}
