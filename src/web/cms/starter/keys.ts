/** Páginas en código que se pueden pasar al CMS con «Crear desde el diseño actual», y su ruta (sin idioma). */
export const STARTER_KEYS = [
  'home',
  'how-it-works',
  'guarantee',
  'verification',
  'become-an-ally',
  'faq',
] as const;
export type StarterKey = (typeof STARTER_KEYS)[number];

export const STARTER_PATHS: Readonly<Record<StarterKey, string>> = {
  home: '/',
  'how-it-works': '/how-it-works',
  guarantee: '/guarantee',
  verification: '/verification',
  'become-an-ally': '/become-an-ally',
  faq: '/faq',
};

export const isStarterKey = (value: unknown): value is StarterKey =>
  typeof value === 'string' && (STARTER_KEYS as readonly string[]).includes(value);
