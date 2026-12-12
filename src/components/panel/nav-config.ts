import type { UserRole } from '@/application/actor';

/**
 * Navegación de los paneles (docs/PLAN-PLATAFORMA-PREMIUM.md §3). Es un módulo de datos puro: lo usan el diseño del
 * servidor (insignias) y el marco del cliente (barra lateral, migas y paleta ⌘K). Los textos viven en
 * `messages/{es,en}/panel.json` bajo `panel.nav.<clave>`.
 */
export type PanelArea = 'admin' | 'ally';

export type PanelIcon =
  | 'today'
  | 'inbox'
  | 'calendar'
  | 'menu'
  | 'earnings'
  | 'reviews'
  | 'profile'
  | 'help'
  | 'overview'
  | 'queue'
  | 'bookings'
  | 'allies'
  | 'money'
  | 'claims'
  | 'users'
  | 'audit'
  | 'settings'
  | 'content'
  | 'media'
  | 'seo'
  | 'disputes'
  | 'mail';

export type PanelNavKey =
  | 'overview'
  | 'queue'
  | 'bookings'
  | 'allies'
  | 'money'
  | 'claims'
  | 'reviews'
  | 'content'
  | 'media'
  | 'seo'
  | 'users'
  | 'audit'
  | 'settings'
  | 'today'
  | 'requests'
  | 'calendar'
  | 'menu'
  | 'earnings'
  | 'profile'
  | 'help'
  | 'disputes'
  | 'emails';

export type PanelNavGroupKey =
  'operate' | 'finance' | 'site' | 'system' | 'work' | 'business' | 'account';

export const CRUMB_KEYS = [
  'dishes',
  'newPackage',
  'editPackage',
  'availability',
  'photos',
  'payouts',
  'exports',
  'applications',
  'blocklist',
  'templates',
] as const;
export type CrumbKey = (typeof CRUMB_KEYS)[number];

export interface PanelNavItem {
  readonly key: PanelNavKey;
  readonly href: string;
  readonly icon: PanelIcon;
  /** Rutas que también activan este elemento (subpáginas que viven en otra URL). */
  readonly match?: readonly string[];
  /** Roles que lo ven (por omisión, solo el del área: `admin` o `ally`). */
  readonly roles?: readonly UserRole[];
  /** Pestaña de la barra inferior en móvil (máximo 4; la quinta es «Más»). */
  readonly mobile?: boolean;
}

export interface PanelNavGroup {
  readonly key: PanelNavGroupKey;
  readonly items: readonly PanelNavItem[];
}

export const ADMIN_NAV: readonly PanelNavGroup[] = [
  {
    key: 'operate',
    items: [
      { key: 'overview', href: '/admin', icon: 'overview', mobile: true },
      { key: 'queue', href: '/admin/queue', icon: 'queue', mobile: true },
      { key: 'bookings', href: '/admin/bookings', icon: 'bookings', mobile: true },
      { key: 'allies', href: '/admin/allies', icon: 'allies', mobile: true },
    ],
  },
  {
    key: 'finance',
    items: [
      { key: 'money', href: '/admin/money', icon: 'money', match: ['/admin/payouts'] },
      { key: 'claims', href: '/admin/claims', icon: 'claims' },
      { key: 'disputes', href: '/admin/disputes', icon: 'disputes' },
      { key: 'reviews', href: '/admin/reviews', icon: 'reviews' },
    ],
  },
  {
    // Contenido, medios y SEO los construye el frente del CMS; el editor solo ve este grupo.
    key: 'site',
    items: [
      { key: 'content', href: '/admin/cms', icon: 'content', roles: ['admin', 'editor'] },
      { key: 'media', href: '/admin/media', icon: 'media', roles: ['admin', 'editor'] },
      { key: 'seo', href: '/admin/seo', icon: 'seo', roles: ['admin', 'editor'] },
    ],
  },
  {
    key: 'system',
    items: [
      { key: 'users', href: '/admin/users', icon: 'users' },
      { key: 'audit', href: '/admin/audit', icon: 'audit' },
      { key: 'emails', href: '/admin/emails', icon: 'mail' },
      { key: 'settings', href: '/admin/settings', icon: 'settings' },
    ],
  },
];

export const ALLY_NAV: readonly PanelNavGroup[] = [
  {
    key: 'work',
    items: [
      { key: 'today', href: '/ally/today', icon: 'today', mobile: true },
      { key: 'requests', href: '/ally/requests', icon: 'inbox', mobile: true },
      {
        key: 'calendar',
        href: '/ally/calendar',
        icon: 'calendar',
        match: ['/ally/availability'],
        mobile: true,
      },
    ],
  },
  {
    key: 'business',
    items: [
      { key: 'menu', href: '/ally/packages', icon: 'menu', match: ['/ally/dishes'] },
      { key: 'earnings', href: '/ally/earnings', icon: 'earnings', mobile: true },
      // Reclamaciones de sus reservas, para responder con su versión y evidencia (F5, M-03).
      { key: 'claims', href: '/ally/claims', icon: 'claims' },
      { key: 'reviews', href: '/ally/reviews', icon: 'reviews' },
    ],
  },
  {
    key: 'account',
    items: [
      { key: 'profile', href: '/ally/profile', icon: 'profile', match: ['/ally/photos'] },
      { key: 'help', href: '/ally/help', icon: 'help' },
    ],
  },
];

/** Subpáginas con nombre propio en las migas (la ruta exacta o su prefijo). */
export const SUBPAGE_CRUMBS: Readonly<Record<string, CrumbKey>> = {
  '/ally/dishes': 'dishes',
  '/ally/packages/new': 'newPackage',
  '/ally/availability': 'availability',
  '/ally/photos': 'photos',
  // Antes que `/admin/payouts`: gana la primera ruta que coincide.
  '/admin/payouts/blocklist': 'blocklist',
  '/admin/payouts': 'payouts',
  '/admin/money/exports': 'exports',
};

export const navFor = (area: PanelArea): readonly PanelNavGroup[] =>
  area === 'admin' ? ADMIN_NAV : ALLY_NAV;

/** Elementos visibles para un rol (por omisión, el área los muestra a su rol natural). */
export function visibleNav(area: PanelArea, role: UserRole): PanelNavGroup[] {
  const natural: UserRole = area === 'admin' ? 'admin' : 'ally';
  return navFor(area)
    .map((group) => ({
      ...group,
      items: group.items.filter((item) => (item.roles ?? [natural]).includes(role)),
    }))
    .filter((group) => group.items.length > 0);
}

/** ¿La ruta actual pertenece a este elemento? `/admin` solo se activa en sí mismo. */
export function isActive(item: PanelNavItem, pathname: string): boolean {
  const roots = [item.href, ...(item.match ?? [])];
  return roots.some((root) =>
    root === '/admin' ? pathname === root : pathname === root || pathname.startsWith(`${root}/`),
  );
}
